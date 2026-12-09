<?php

namespace App\Http\Controllers\Api\V1\Scheduling;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Domain\Scheduling\SchedulePlanner;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Classroom;
use App\Models\CourseAssignment;
use App\Models\Schedule;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-EDT-01 à F-EDT-03 : préparer, publier, déplacer, annuler, consulter les séances.
 * Les dates sont reçues en ISO 8601 avec fuseau, persistées en UTC (§10.6).
 */
class ScheduleController extends ApiController
{
    public const TYPES = ['CM', 'TD', 'TP', 'exam'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'class_id' => ['nullable', 'integer'], 'status' => ['nullable', 'string']]);
        $query = $this->localQuery(Schedule::class)
            ->when($request->query('class_id'), fn ($q, $c) => $q->whereIn('assignment_id', $this->localQuery(CourseAssignment::class)->where('class_id', (int) $c)->select('id')))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $f) => $q->where('ends_at', '>', CarbonImmutable::parse($f)->utc()))
            ->when($request->query('to'), fn ($q, $t) => $q->where('starts_at', '<', CarbonImmutable::parse($t)->utc()))
            ->orderBy('starts_at')->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Schedule $s) => self::present($s)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);

        $schedule = DB::transaction(function () use ($data) {
            $assignment = $this->activeAssignment($data['assignment_id']);
            [$start, $end] = [CarbonImmutable::parse($data['starts_at'])->utc(), CarbonImmutable::parse($data['ends_at'])->utc()];
            $classroomId = $this->classroom($data['classroom_id'] ?? null, $data['remote_url'] ?? null);
            SchedulePlanner::lock($assignment, $classroomId);
            SchedulePlanner::assertFree($assignment, $classroomId, $start, $end);

            $schedule = Schedule::query()->create([
                'institution_id' => $this->institutionId(), 'assignment_id' => $assignment->id, 'classroom_id' => $classroomId,
                'starts_at' => $start, 'ends_at' => $end, 'type' => $data['type'], 'remote_url' => $data['remote_url'] ?? null,
                'status' => 'draft', 'revision' => 1,
            ]);
            Audit::record('schedule.created', 'schedule', $schedule->id, [], institutionId: $this->institutionId());

            return $schedule;
        });

        return $this->created(['id' => $schedule->id, 'status' => $schedule->status, 'revision' => $schedule->revision]);
    }

    /** Déplacement (F-EDT-02) : nouvel intervalle/salle, conflits recontrôlés, version et motif. */
    public function update(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $this->validated($request, creating: false);

        $schedule = DB::transaction(function () use ($data, $id) {
            /** @var Schedule $schedule */
            $schedule = $this->local(Schedule::class, $id, lock: true);
            Revision::check($schedule, $data['revision']);
            if (! in_array($schedule->status, SchedulePlanner::ACTIVE, true)) {
                throw ApiException::conflict('INVALID_STATE', 'Une séance annulée ne peut plus être déplacée.');
            }
            $assignment = $this->activeAssignment($schedule->assignment_id);
            $start = CarbonImmutable::parse($data['starts_at'] ?? $schedule->starts_at)->utc();
            $end = CarbonImmutable::parse($data['ends_at'] ?? $schedule->ends_at)->utc();
            if ($start >= $end) {
                throw ApiException::rule('INVALID_INTERVAL', 'Le début doit précéder la fin.', ['ends_at' => ['Intervalle vide.']]);
            }
            $classroomId = array_key_exists('classroom_id', $data) || array_key_exists('remote_url', $data)
                ? $this->classroom($data['classroom_id'] ?? null, $data['remote_url'] ?? null)
                : $schedule->classroom_id;
            SchedulePlanner::lock($assignment, $classroomId, $schedule->classroom_id);
            SchedulePlanner::assertFree($assignment, $classroomId, $start, $end, $schedule->id);

            $wasPublished = $schedule->status === 'published';
            $schedule->fill(['starts_at' => $start, 'ends_at' => $end, 'classroom_id' => $classroomId,
                'remote_url' => $classroomId === null ? ($data['remote_url'] ?? $schedule->remote_url) : null]);
            Revision::bump($schedule);
            $schedule->save();
            Audit::record('schedule.moved', 'schedule', $schedule->id, ['revision' => $schedule->revision], $data['reason'] ?? null, $this->institutionId());
            if ($wasPublished) {
                $this->notify($schedule, $assignment, 'schedule.changed');
            }

            return $schedule;
        });

        return new JsonResponse(['id' => $schedule->id, 'status' => $schedule->status, 'revision' => $schedule->revision]);
    }

    public function publish(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:2000']]);

        $schedule = DB::transaction(function () use ($data, $id) {
            /** @var Schedule $schedule */
            $schedule = $this->local(Schedule::class, $id, lock: true);
            Revision::check($schedule, $data['revision']);
            if ($schedule->status !== 'draft') {
                throw ApiException::conflict('INVALID_STATE', 'Seule une séance brouillon peut être publiée.');
            }
            // « Absence d'enseignant empêche publication » (F-ORG-03) ; conflits recontrôlés (F-EDT-02).
            $assignment = $this->activeAssignment($schedule->assignment_id);
            SchedulePlanner::lock($assignment, $schedule->classroom_id);
            SchedulePlanner::assertFree($assignment, $schedule->classroom_id, $schedule->starts_at, $schedule->ends_at, $schedule->id);
            $schedule->status = 'published';
            Revision::bump($schedule);
            $schedule->save();
            Audit::record('schedule.published', 'schedule', $schedule->id, ['revision' => $schedule->revision], $data['reason'] ?? null, $this->institutionId());
            $this->notify($schedule, $assignment, 'schedule.published');

            return $schedule;
        });

        return new JsonResponse(['status' => $schedule->status, 'revision' => $schedule->revision]);
    }

    public function cancel(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:2000']]);

        $schedule = DB::transaction(function () use ($data, $id) {
            /** @var Schedule $schedule */
            $schedule = $this->local(Schedule::class, $id, lock: true);
            Revision::check($schedule, $data['revision']);
            if ($schedule->status === 'cancelled') {
                throw ApiException::conflict('INVALID_STATE', 'Séance déjà annulée.');
            }
            $wasPublished = $schedule->status === 'published';
            // L'ancien créneau reste visible à titre informatif, sans réservation active.
            $schedule->status = 'cancelled';
            Revision::bump($schedule);
            $schedule->save();
            Audit::record('schedule.cancelled', 'schedule', $schedule->id, [], $data['reason'], $this->institutionId());
            if ($wasPublished) {
                $assignment = CourseAssignment::query()->find($schedule->assignment_id);
                $this->notify($schedule, $assignment, 'schedule.cancelled');
            }

            return $schedule;
        });

        return new JsonResponse(['status' => $schedule->status, 'revision' => $schedule->revision]);
    }

    /** F-EDT-03 : agenda de l'acteur — séances publiées (et annulées, distinguées), jamais de brouillon. */
    public function mine(Request $request): JsonResponse
    {
        $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from']]);
        $ctx = $this->context();
        $assignmentIds = LocalScope::teacher($ctx) !== null
            ? LocalScope::teacherAssignmentIds($ctx)
            : LocalScope::studentAssignments($ctx)->pluck('id')->all();

        $query = $this->localQuery(Schedule::class)->whereIn('assignment_id', $assignmentIds)
            ->whereIn('status', ['published', 'cancelled'])
            ->where('ends_at', '>', CarbonImmutable::parse($request->query('from'))->utc())
            ->where('starts_at', '<', CarbonImmutable::parse($request->query('to'))->utc())
            ->orderBy('starts_at')->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Schedule $s) => self::present($s, withDetails: true)));
    }

    public static function present(Schedule $s, bool $withDetails = false): array
    {
        $data = [
            'id' => $s->id, 'assignment_id' => $s->assignment_id, 'classroom_id' => $s->classroom_id,
            'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at, 'type' => $s->type, 'remote_url' => $s->remote_url,
            'status' => $s->status, 'revision' => $s->revision,
        ];
        if ($withDetails) {
            $details = DB::table('course_assignments as ca')
                ->join('curriculum_subjects as cs', 'cs.id', '=', 'ca.curriculum_subject_id')
                ->join('subjects', 'subjects.id', '=', 'cs.subject_id')
                ->join('classes', 'classes.id', '=', 'ca.class_id')
                ->where('ca.id', $s->assignment_id)->first(['subjects.code as subject_code', 'subjects.name as subject_name', 'classes.code as class_code']);
            $data['subject'] = ['code' => $details?->subject_code, 'name' => $details?->subject_name];
            $data['class_code'] = $details?->class_code;
            $data['classroom_code'] = $s->classroom_id ? Classroom::query()->whereKey($s->classroom_id)->value('code') : null;
        }

        return $data;
    }

    private function validated(Request $request, bool $creating): array
    {
        $rules = [
            'classroom_id' => ['nullable', 'integer'],
            'remote_url' => ['nullable', 'url:https', 'max:500'],
        ];
        if ($creating) {
            $rules += [
                'assignment_id' => ['required', 'integer'],
                'starts_at' => ['required', 'date'],
                'ends_at' => ['required', 'date', 'after:starts_at'],
                'type' => ['required', 'in:'.implode(',', self::TYPES)],
            ];
        } else {
            $rules += [
                'starts_at' => ['sometimes', 'date'],
                'ends_at' => ['sometimes', 'date'],
                'revision' => ['required', 'integer'],
                'reason' => ['required', 'string', 'max:2000'],
            ];
        }

        return $request->validate($rules);
    }

    private function activeAssignment(int $id): CourseAssignment
    {
        $assignment = $this->localQuery(CourseAssignment::class)->whereKey($id)->first()
            ?? throw ApiException::rule('INVALID_REFERENCE', 'Affectation inconnue.', ['assignment_id' => ['Valeur inconnue.']]);
        if ($assignment->status !== LocalScope::ASSIGNMENT_ACTIVE
            || DB::table('teachers')->where('id', $assignment->teacher_id)->value('status') !== LocalScope::TEACHER_ACTIVE) {
            throw ApiException::rule('ASSIGNMENT_INACTIVE', 'L\'affectation ou son enseignant n\'est pas actif.', ['assignment_id' => ['Affectation inactive.']]);
        }

        return $assignment;
    }

    /** Séance en présentiel : salle locale active ; à distance : lien autorisé (https) sans salle. */
    private function classroom(?int $classroomId, ?string $remoteUrl): ?int
    {
        if ($classroomId === null) {
            if ($remoteUrl === null) {
                throw ApiException::rule('LOCATION_REQUIRED', 'Indiquez une salle ou un lien de séance à distance.', ['classroom_id' => ['Salle ou lien requis.']]);
            }

            return null;
        }
        $room = $this->localQuery(Classroom::class)->whereKey($classroomId)->where('status', 'active')->first()
            ?? throw ApiException::rule('INVALID_REFERENCE', 'Salle inconnue ou archivée.', ['classroom_id' => ['Valeur inconnue.']]);

        return $room->id;
    }

    private function notify(Schedule $schedule, CourseAssignment $assignment, string $kind): void
    {
        $i = $schedule->institution_id;
        $recipients = array_merge(Recipients::classStudents($i, $assignment->class_id), Recipients::teacherUser($i, $assignment->teacher_id));
        // Une notification par destinataire et par version (T-EDT-02).
        Outbox::emit($kind, "schedule.{$schedule->id}.v{$schedule->revision}", $recipients, 'schedule', $schedule->id, $i);
    }
}
