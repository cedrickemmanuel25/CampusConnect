<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Domain\Access\LocalScope;
use App\Domain\Attendance\AttendancePolicy;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceJustification;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSheet;
use App\Models\CourseAssignment;
use App\Models\Enrollment;
use App\Models\InstitutionSetting;
use App\Models\Schedule;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-ASS-01 à F-ASS-04 — Présences et assiduité (§10.8, RG-24 à RG-26).
 * Une feuille par séance (unicité schedule_id), une ligne par inscription éligible à la date de la
 * séance. Non renseigné n'est pas absent. Feuille brouillon → soumise ; après soumission, toute
 * modification passe par une correction validée par une personne distincte (T-ASS-02) ou par la
 * décision sur un justificatif. Un enseignant étranger à la séance reçoit 404 (T-ASS-01).
 */
class AttendanceController extends ApiController
{
    /* ---------------------------------------------------------------- F-ASS-01 */

    public function show(int $institution, string $id): JsonResponse
    {
        [$schedule, $assignment] = $this->schedule($id, write: false);
        $sheet = AttendanceSheet::query()->where('institution_id', $schedule->institution_id)->where('schedule_id', $schedule->id)->first();
        $records = $sheet ? AttendanceRecord::query()->where('institution_id', $sheet->institution_id)->where('sheet_id', $sheet->id)->get()->keyBy('enrollment_id') : collect();
        $roster = $this->roster($schedule, $assignment);

        return new JsonResponse([
            'sheet' => $sheet ? ['id' => $sheet->id, 'status' => $sheet->status, 'submitted_at' => $sheet->submitted_at] : null,
            'schedule' => ['id' => $schedule->id, 'starts_at' => $schedule->starts_at, 'ends_at' => $schedule->ends_at, 'status' => $schedule->status],
            'roster' => $roster->map(fn ($e) => [
                'enrollment_id' => $e->id, 'matricule' => $e->matricule, 'first_name' => $e->first_name, 'last_name' => $e->last_name,
                'record' => ($r = $records->get($e->id)) ? ['id' => $r->id, 'status' => $r->status, 'arrived_at' => $r->arrived_at,
                    'comment' => $r->comment, 'revision' => $r->revision] : null,
            ])->values()->all(),
            'revision' => $sheet?->revision ?? 0,
        ]);
    }

    public function save(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'records' => ['present', 'array'],
            'records.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'records.*.status' => ['required', Rule::in(AttendancePolicy::TEACHER_STATUSES)],
            'records.*.arrived_at' => ['nullable', 'date', 'required_if:records.*.status,late'],
            'records.*.comment' => ['nullable', 'string', 'max:500'],
            'submit' => ['required', 'boolean'],
        ]);

        $sheet = DB::transaction(function () use ($data, $id) {
            [$schedule, $assignment] = $this->schedule($id, write: true, lock: true);
            $i = $schedule->institution_id;
            $sheet = AttendanceSheet::query()->where('institution_id', $i)->where('schedule_id', $schedule->id)->lockForUpdate()->first();
            if ((int) ($sheet?->revision ?? 0) !== (int) $data['revision']) {
                throw ApiException::revisionConflict((int) ($sheet?->revision ?? 0));
            }
            if ($sheet !== null && $sheet->status !== 'draft') {
                throw ApiException::conflict('SHEET_LOCKED', 'Feuille soumise : passer par une demande de correction.');
            }
            $roster = $this->roster($schedule, $assignment)->keyBy('id');
            $unknown = array_diff(array_column($data['records'], 'enrollment_id'), $roster->keys()->all());
            if ($unknown !== []) {
                throw ApiException::rule('RECORDS_INVALID', 'Inscription hors de la liste de la séance.', ['records' => ['Inscriptions inconnues : '.implode(', ', $unknown).'.']]);
            }
            $sheet ??= AttendanceSheet::query()->create(['institution_id' => $i, 'schedule_id' => $schedule->id,
                'recorded_by' => $this->membershipId(), 'status' => 'draft', 'revision' => 0]);
            $existing = AttendanceRecord::query()->where('institution_id', $i)->where('sheet_id', $sheet->id)->get()->keyBy('enrollment_id');
            foreach ($data['records'] as $row) {
                $values = ['status' => $row['status'], 'arrived_at' => $row['status'] === 'late' ? CarbonImmutable::parse($row['arrived_at'])->utc() : null,
                    'comment' => $row['comment'] ?? null];
                $record = $existing->get($row['enrollment_id']);
                if ($record === null) {
                    AttendanceRecord::query()->create(['institution_id' => $i, 'sheet_id' => $sheet->id, 'enrollment_id' => $row['enrollment_id'], 'revision' => 1] + $values);
                    continue;
                }
                $record->fill($values);
                if ($record->isDirty()) {
                    Revision::bump($record);
                    $record->save();
                }
            }
            $missing = $roster->count() - AttendanceRecord::query()->where('institution_id', $i)->where('sheet_id', $sheet->id)->count();
            if ($data['submit']) {
                if ($missing > 0) {
                    throw ApiException::rule('SHEET_INCOMPLETE', 'Chaque inscrit doit avoir une ligne (éventuellement « non renseigné »).', ['records' => ["{$missing} ligne(s) manquante(s)."]]);
                }
                $sheet->status = 'submitted';
                $sheet->submitted_at = now();
                $sheet->recorded_by = $this->membershipId();
                Audit::record('attendance.submitted', 'attendance_sheet', $sheet->id, ['schedule_id' => $schedule->id], institutionId: $i);
            }
            Revision::bump($sheet);
            $sheet->save();
            $sheet->setAttribute('missing_count', $missing);

            return $sheet;
        });

        return new JsonResponse(['sheet_id' => $sheet->id, 'revision' => $sheet->revision, 'status' => $sheet->status, 'missing_count' => $sheet->missing_count]);
    }

    /* ---------------------------------------------------------------- F-ASS-02 */

    public function proposeCorrection(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'proposed_status' => ['required', Rule::in(AttendancePolicy::TEACHER_STATUSES)],
            'reason' => ['required', 'string', 'max:1000'],
            'evidence_file_id' => ['nullable', 'integer'],
            'revision' => ['required', 'integer'],
        ]);
        FileStore::assertOwned($data['evidence_file_id'] ?? null, $request->user()->id, $this->institutionId(), 'evidence_file_id');

        $correction = DB::transaction(function () use ($data, $id) {
            $record = $this->local(AttendanceRecord::class, $id, true);
            $sheet = AttendanceSheet::query()->find($record->sheet_id);
            $this->schedule((string) $sheet->schedule_id, write: true);
            if ($sheet->status !== 'submitted') {
                throw ApiException::rule('SHEET_NOT_SUBMITTED', 'Une feuille brouillon se corrige directement.');
            }
            Revision::check($record, $data['revision']);
            if ($record->status === $data['proposed_status']) {
                throw ApiException::rule('NO_CHANGE', 'Le statut proposé est identique.', ['proposed_status' => ['Aucun changement.']]);
            }
            if (AttendanceCorrection::query()->where('institution_id', $record->institution_id)->where('record_id', $record->id)->where('status', 'pending')->exists()) {
                throw ApiException::conflict('CORRECTION_PENDING', 'Une demande de correction est déjà en cours pour cette ligne.');
            }
            $correction = AttendanceCorrection::query()->create([
                'institution_id' => $record->institution_id, 'record_id' => $record->id, 'requested_by' => $this->membershipId(),
                'old_status' => $record->status, 'new_status' => $data['proposed_status'], 'reason' => $data['reason'],
                'evidence_file_id' => $data['evidence_file_id'] ?? null, 'status' => 'pending', 'revision' => 1,
            ]);
            Audit::record('attendance.correction_requested', 'attendance_correction', $correction->id,
                ['record_id' => $record->id, 'old' => $record->status, 'new' => $data['proposed_status']], $data['reason'], $record->institution_id);

            return $correction;
        });

        return $this->created(['correction_id' => $correction->id, 'status' => $correction->status, 'revision' => $correction->revision]);
    }

    public function corrections(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'refused'])]]);
        $query = $this->localQuery(AttendanceCorrection::class)->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (AttendanceCorrection $c) => [
            'id' => $c->id, 'record_id' => $c->record_id, 'old_status' => $c->old_status, 'new_status' => $c->new_status, 'reason' => $c->reason,
            'has_evidence' => $c->evidence_file_id !== null, 'status' => $c->status, 'requested_by' => $c->requested_by,
            'decided_by' => $c->decided_by, 'revision' => $c->revision, 'created_at' => $c->created_at,
        ]));
    }

    public function decideCorrection(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'refuse'])],
            'reason' => ['required', 'string', 'max:1000'],
            'revision' => ['required', 'integer'],
        ]);

        $correction = DB::transaction(function () use ($data, $id) {
            $correction = $this->local(AttendanceCorrection::class, $id, true);
            Revision::check($correction, $data['revision']);
            if ($correction->status !== 'pending') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Correction déjà décidée.');
            }
            if ($correction->requested_by === $this->membershipId()) {
                throw ApiException::forbidden('L\'auteur ne valide pas sa propre correction.', 'DISTINCT_VALIDATOR_REQUIRED');
            }
            $record = AttendanceRecord::query()->whereKey($correction->record_id)->lockForUpdate()->first();
            if ($data['decision'] === 'approve') {
                if ($record->status !== $correction->old_status) {
                    throw ApiException::conflict('RECORD_CHANGED', 'La ligne a changé depuis la demande : nouvelle demande nécessaire.');
                }
                $this->applyStatus($record, $correction->new_status, 'attendance_correction', $correction->id);
            }
            $correction->status = $data['decision'] === 'approve' ? 'approved' : 'refused';
            $correction->decided_by = $this->membershipId();
            Revision::bump($correction);
            $correction->save();
            Audit::record('attendance.correction_'.$correction->status, 'attendance_correction', $correction->id,
                ['record_id' => $record->id, 'old' => $correction->old_status, 'new' => $correction->new_status], $data['reason'], $correction->institution_id);
            $correction->setAttribute('record_revision', $record->revision);

            return $correction;
        });

        return new JsonResponse(['correction_id' => $correction->id, 'status' => $correction->status, 'record_revision' => $correction->record_revision]);
    }

    /* ---------------------------------------------------------------- F-ASS-03 */

    public function mine(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => ['nullable', 'integer']]);
        $student = LocalScope::student($this->context()) ?? throw ApiException::notFound();
        $i = $student->institution_id;
        $enrollmentIds = Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)->pluck('id');
        $base = fn () => AttendanceRecord::query()->where('attendance_records.institution_id', $i)->whereIn('attendance_records.enrollment_id', $enrollmentIds)
            ->join('attendance_sheets as sh', 'sh.id', '=', 'attendance_records.sheet_id')->where('sh.status', 'submitted')
            ->join('schedules as s', 's.id', '=', 'sh.schedule_id')
            ->join('course_assignments as ca', 'ca.id', '=', 's.assignment_id')
            ->when($request->query('semester_id'), fn ($q, $sem) => $q->where('ca.semester_id', $sem));

        $page = Paginator::cursor($base()->join('curriculum_subjects as cs', 'cs.id', '=', 'ca.curriculum_subject_id')
            ->join('subjects as sub', 'sub.id', '=', 'cs.subject_id')
            ->select(['attendance_records.*', 's.starts_at', 's.ends_at', 's.type', 'sub.name as subject_name']),
            $request, fn ($r) => [
                'id' => $r->id, 'schedule' => ['starts_at' => $r->starts_at, 'ends_at' => $r->ends_at, 'type' => $r->type, 'subject' => $r->subject_name],
                'status' => $r->status, 'arrived_at' => $r->arrived_at,
                'justification' => AttendanceJustification::query()->where('institution_id', $r->institution_id)->where('record_id', $r->id)
                    ->orderByDesc('id')->value('status'),
            ], 'records');
        $counts = $base()->groupBy('attendance_records.status')->selectRaw('attendance_records.status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $counts += $this->excludedSessions($i, $student->id, $request->query('semester_id'));
        $policy = AttendancePolicy::for($i);

        return new JsonResponse($page + ['counts' => $counts, 'summary' => AttendancePolicy::rate($counts, $policy)]);
    }

    public function justify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'record_id' => ['required', 'integer'],
            'reason_category' => ['required', 'string', 'max:32', 'alpha_dash'],
            'file_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        FileStore::assertOwned($data['file_id'] ?? null, $request->user()->id, $this->institutionId(), 'file_id');

        $justification = DB::transaction(function () use ($data) {
            $student = LocalScope::student($this->context()) ?? throw ApiException::notFound();
            $i = $student->institution_id;
            // T-ASS-03 : la ligne doit appartenir à une inscription du demandeur (sinon 404).
            $record = AttendanceRecord::query()->where('institution_id', $i)->whereKey($data['record_id'])
                ->whereIn('enrollment_id', Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)->select('id'))
                ->lockForUpdate()->first() ?? throw ApiException::notFound();
            $sheet = AttendanceSheet::query()->find($record->sheet_id);
            if ($sheet->status !== 'submitted' || ! in_array($record->status, ['absent', 'late'], true)) {
                throw ApiException::rule('NOT_JUSTIFIABLE', 'Seule une absence ou un retard confirmé se justifie.', ['record_id' => ['Ligne non justifiable.']]);
            }
            $days = AttendancePolicy::for($i)['justification_days'];
            if ($days !== null && $sheet->submitted_at->addDays((int) $days)->isPast()) {
                throw ApiException::rule('JUSTIFICATION_DEADLINE', 'Le délai de justification est dépassé.', ['record_id' => ["Délai : {$days} jour(s)."]]);
            }
            if (AttendanceJustification::query()->where('institution_id', $i)->where('record_id', $record->id)->whereIn('status', ['pending', 'accepted'])->exists()) {
                throw ApiException::conflict('JUSTIFICATION_EXISTS', 'Un justificatif est déjà en cours ou accepté pour cette ligne.');
            }
            $justification = AttendanceJustification::query()->create([
                'institution_id' => $i, 'record_id' => $record->id, 'requester_id' => $this->membershipId(),
                'reason_category' => $data['reason_category'], 'file_id' => $data['file_id'] ?? null, 'note' => $data['note'] ?? null,
                'status' => 'pending', 'revision' => 1,
            ]);
            Audit::record('attendance.justification_submitted', 'attendance_justification', $justification->id, ['record_id' => $record->id], institutionId: $i);

            return $justification;
        });

        return $this->created(['justification_id' => $justification->id, 'status' => $justification->status]);
    }

    /* ---------------------------------------------------------------- F-ASS-04 */

    public function justifications(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'accepted', 'refused'])], 'class_id' => ['nullable', 'integer']]);
        $query = $this->localQuery(AttendanceJustification::class)
            ->when($request->query('status'), fn ($q, $s) => $q->where('attendance_justifications.status', $s))
            ->when($request->query('class_id'), fn ($q, $c) => $q->whereIn('record_id', AttendanceRecord::query()
                ->join('enrollments as e', 'e.id', '=', 'attendance_records.enrollment_id')->where('e.class_id', $c)->select('attendance_records.id')));

        return new JsonResponse(Paginator::cursor($query, $request, fn (AttendanceJustification $j) => [
            'id' => $j->id, 'record_id' => $j->record_id, 'reason_category' => $j->reason_category, 'note' => $j->note,
            'has_file' => $j->file_id !== null, 'file_id' => $j->file_id, 'status' => $j->status, 'revision' => $j->revision, 'created_at' => $j->created_at,
        ]));
    }

    public function decideJustification(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'refuse'])],
            'reason' => ['required', 'string', 'max:1000'],
            'revision' => ['required', 'integer'],
        ]);

        $justification = DB::transaction(function () use ($data, $id) {
            $justification = $this->local(AttendanceJustification::class, $id, true);
            Revision::check($justification, $data['revision']);
            if ($justification->status !== 'pending') {
                throw ApiException::conflict('INVALID_TRANSITION', 'Justificatif déjà instruit.');
            }
            $record = AttendanceRecord::query()->whereKey($justification->record_id)->lockForUpdate()->first();
            // Justifié n'est pas présent : seule une absence devient « excused », un retard reste un retard.
            if ($data['decision'] === 'accept' && $record->status === 'absent') {
                $this->applyStatus($record, 'excused', 'attendance_justification', $justification->id, $data['reason']);
            }
            $justification->status = $data['decision'] === 'accept' ? 'accepted' : 'refused';
            $justification->decided_by = $this->membershipId();
            $justification->decision_reason = $data['reason'];
            Revision::bump($justification);
            $justification->save();
            Outbox::emit('attendance.justification_decided', "attendance_justification.{$justification->id}.{$justification->status}",
                Recipients::memberships([$justification->requester_id]), 'attendance_justification', $justification->id, $justification->institution_id);
            Audit::record('attendance.justification_'.$justification->status, 'attendance_justification', $justification->id,
                ['record_id' => $record->id], $data['reason'], $justification->institution_id);
            $justification->setAttribute('record_status', $record->status);

            return $justification;
        });

        return new JsonResponse(['justification_id' => $justification->id, 'status' => $justification->status, 'record_status' => $justification->record_status]);
    }

    /**
     * Rapport agrégé (T-ASS-04) : séances annulées et lignes non renseignées hors dénominateur,
     * aucun motif ni commentaire individuel dans le rapport collectif.
     */
    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}\/\d{4}-\d{2}-\d{2}$/'],
            'campus_id' => ['nullable', 'integer'],
            'class_id' => ['nullable', 'integer'],
        ]);
        [$from, $to] = explode('/', $data['period']);
        if ($from > $to) {
            throw ApiException::rule('PERIOD_INVALID', 'Période invalide.', ['period' => ['Début postérieur à la fin.']]);
        }
        $i = $this->institutionId();
        $tz = InstitutionSetting::query()->where('institution_id', $i)->value('timezone') ?? config('app.timezone');
        $start = CarbonImmutable::parse($from, $tz)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $tz)->addDay()->startOfDay()->utc();
        $schedules = fn () => DB::table('schedules')->where('schedules.institution_id', $i)
            ->where('schedules.starts_at', '>=', $start)->where('schedules.starts_at', '<', $end)
            ->join('course_assignments as ca', 'ca.id', '=', 'schedules.assignment_id')
            ->when($data['class_id'] ?? null, fn ($q, $c) => $q->where('ca.class_id', $c))
            ->when($data['campus_id'] ?? null, fn ($q, $c) => $q->whereIn('ca.class_id', DB::table('class_campuses')->where('institution_id', $i)->where('campus_id', $c)->select('class_id')));

        $counts = $schedules()->where('schedules.status', 'published')
            ->join('attendance_sheets as sh', fn ($j) => $j->on('sh.schedule_id', '=', 'schedules.id')->where('sh.status', 'submitted'))
            ->join('attendance_records as r', 'r.sheet_id', '=', 'sh.id')
            ->groupBy('r.status')->selectRaw('r.status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $counts['cancelled_sessions'] = $schedules()->where('schedules.status', 'cancelled')->count();
        $counts['sessions_without_sheet'] = $schedules()->where('schedules.status', 'published')->where('schedules.ends_at', '<', now())
            ->whereNotExists(fn ($q) => $q->from('attendance_sheets as sh2')->whereColumn('sh2.schedule_id', 'schedules.id')->where('sh2.status', 'submitted'))->count();
        $policy = AttendancePolicy::for($i);
        $summary = AttendancePolicy::rate($counts, $policy);
        $summary['excluded']['cancelled'] = $counts['cancelled_sessions'];
        $summary['excluded']['sessions_without_sheet'] = $counts['sessions_without_sheet'];

        return new JsonResponse(['period' => $data['period'], 'aggregate' => $summary, 'counts' => $counts,
            'alert' => $policy['alert_threshold'] !== null && $summary['rate'] !== null && $summary['rate'] < (float) $policy['alert_threshold']]);
    }

    /* ---------------------------------------------------------------- internes */

    /**
     * Séance accessible : enseignant affecté (lecture/écriture) ; validateurs et rapporteurs en
     * lecture. Séance brouillon : introuvable ; annulée : exclue de la saisie.
     *
     * @return array{0: Schedule, 1: CourseAssignment}
     */
    private function schedule(string $id, bool $write, bool $lock = false): array
    {
        $schedule = $this->local(Schedule::class, $id, $lock);
        $assignment = CourseAssignment::query()->find($schedule->assignment_id);
        $teacher = LocalScope::teacher($this->context());
        $assigned = $teacher !== null && $assignment->teacher_id === $teacher->id && $assignment->status === LocalScope::ASSIGNMENT_ACTIVE;
        $reader = $this->context()->can('attendance.approve') || $this->context()->can('attendance.report');
        if (! $assigned && ($write || ! $reader)) {
            throw ApiException::notFound();
        }
        if ($schedule->status === 'draft') {
            throw ApiException::notFound();
        }
        if ($write && $schedule->status !== 'published') {
            throw ApiException::rule('SCHEDULE_CANCELLED', 'Séance annulée : aucune présence à saisir.');
        }

        return [$schedule, $assignment];
    }

    /** Inscriptions éligibles à la date de la séance, couvertes par le contrat éventuel (RG-24). */
    private function roster(Schedule $schedule, CourseAssignment $assignment): Collection
    {
        $tz = InstitutionSetting::query()->where('institution_id', $schedule->institution_id)->value('timezone') ?? config('app.timezone');
        $date = CarbonImmutable::parse($schedule->starts_at)->setTimezone($tz)->toDateString();

        return Enrollment::query()->where('enrollments.institution_id', $schedule->institution_id)->where('enrollments.class_id', $assignment->class_id)
            ->where('enrollments.starts_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('enrollments.ends_on')->orWhere('enrollments.ends_on', '>=', $date))
            ->whereNotIn('enrollments.status', ['cancelled'])
            ->join('students as st', 'st.id', '=', 'enrollments.student_id')
            ->orderBy('st.last_name')->orderBy('st.first_name')
            ->get(['enrollments.*', 'st.matricule', 'st.first_name', 'st.last_name'])
            ->filter(fn (Enrollment $e) => LocalScope::enrollmentCoversSubject($e, $assignment->curriculum_subject_id))
            ->values();
    }

    /** Applique un nouveau statut en conservant la trace (correction historisée, notification). */
    private function applyStatus(AttendanceRecord $record, string $status, string $sourceType, int $sourceId, ?string $reason = null): void
    {
        if ($sourceType === 'attendance_justification') {
            AttendanceCorrection::query()->create([
                'institution_id' => $record->institution_id, 'record_id' => $record->id, 'requested_by' => $this->membershipId(),
                'decided_by' => $this->membershipId(), 'old_status' => $record->status, 'new_status' => $status,
                'reason' => $reason ?? "Justificatif #{$sourceId}", 'status' => 'approved', 'revision' => 1,
            ]);
        }
        $record->status = $status;
        Revision::bump($record);
        $record->save();
        Outbox::emit('attendance.record_changed', "attendance_record.{$record->id}.v{$record->revision}",
            Recipients::enrollmentUsers($record->institution_id, [$record->enrollment_id]), 'attendance_record', $record->id, $record->institution_id);
    }

    /** Séances exclues du dénominateur pour un étudiant : annulées, et passées sans feuille soumise. */
    private function excludedSessions(int $i, int $studentId, ?string $semesterId): array
    {
        $base = fn () => DB::table('schedules')->where('schedules.institution_id', $i)
            ->join('course_assignments as ca', 'ca.id', '=', 'schedules.assignment_id')
            ->join('enrollments as e', fn ($j) => $j->on('e.class_id', '=', 'ca.class_id')->where('e.student_id', $studentId))
            ->when($semesterId, fn ($q, $s) => $q->where('ca.semester_id', $s));

        return [
            'cancelled' => $base()->where('schedules.status', 'cancelled')->distinct()->count('schedules.id'),
            'sessions_without_sheet' => $base()->where('schedules.status', 'published')->where('schedules.ends_at', '<', now())
                ->whereNotExists(fn ($q) => $q->from('attendance_sheets as sh')->whereColumn('sh.schedule_id', 'schedules.id')->where('sh.status', 'submitted'))
                ->distinct()->count('schedules.id'),
        ];
    }
}
