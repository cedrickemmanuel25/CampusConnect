<?php

namespace App\Http\Controllers\Api\V1\Path;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Domain\Students\Enrollments;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\ClassGroup;
use App\Models\Curriculum;
use App\Models\Enrollment;
use App\Models\EnrollmentTransition;
use App\Models\JuryDecision;
use App\Models\ProgramCampus;
use App\Models\Student;
use App\Models\StudentCompletion;
use App\Models\StudyContract;
use App\Models\StudyContractUnit;
use App\Models\TeachingUnit;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-PAR-02 à F-PAR-05 — Contrat pédagogique, transitions de parcours, historique, clôture.
 * RG-20 : inscription administrative et contrat pédagogique sont deux états distincts.
 * RG-21 : la réinscription crée un nouvel enregistrement ; transfert, interruption et sortie sont
 * des transitions datées ; les résultats antérieurs ne sont jamais écrasés (T-PAR-03).
 */
class PathController extends ApiController
{
    public const TRANSITIONS = ['reenrollment', 'internal_transfer', 'interruption', 'resumption', 'exit'];

    /* ---------------------------------------------------------------- F-PAR-02 */

    public function showContract(Request $request, int $institution, string $id): JsonResponse
    {
        $enrollment = $this->local(Enrollment::class, $id);
        $owner = ($student = LocalScope::student($this->context())) !== null && $student->id === $enrollment->student_id;
        if (! $owner && ! $this->context()->can('enrollment.manage') && ! $this->context()->can('student.read')) {
            throw ApiException::notFound();
        }
        $contract = StudyContract::query()->where('institution_id', $enrollment->institution_id)->where('enrollment_id', $enrollment->id)
            ->orderByDesc('revision')->first();

        return new JsonResponse([
            'enrollment_id' => $enrollment->id,
            'contract' => $contract ? $this->presentContract($contract) : null,
            'state' => $contract === null ? 'awaiting_contract' : $contract->status,
            'revision' => $contract?->revision ?? 0,
        ]);
    }

    /**
     * Nouvelle révision immuable du contrat : soumise tant que la validation administrative est
     * en attente, approuvée sinon (la révision approuvée précédente devient « replaced »).
     */
    public function putContract(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'administrative_status' => ['required', Rule::in(['pending', 'validated'])],
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['integer', 'distinct'],
            'electives' => ['nullable', 'array'],
            'electives.*' => ['integer', 'distinct'],
            'campus_id' => ['required', 'integer'],
        ]);

        $contract = DB::transaction(function () use ($data, $id) {
            $enrollment = $this->local(Enrollment::class, $id, true);
            if ($enrollment->status !== LocalScope::ENROLLMENT_ACTIVE) {
                throw ApiException::rule('ENROLLMENT_INACTIVE', 'L\'inscription n\'est pas active.');
            }
            $i = $enrollment->institution_id;
            $current = StudyContract::query()->where('institution_id', $i)->where('enrollment_id', $enrollment->id)->orderByDesc('revision')->lockForUpdate()->first();
            if ((int) ($current?->revision ?? 0) !== (int) $data['revision']) {
                throw ApiException::revisionConflict((int) ($current?->revision ?? 0));
            }
            $class = ClassGroup::query()->find($enrollment->class_id);
            $electives = $data['electives'] ?? [];
            if (array_intersect($electives, $data['unit_ids']) !== []) {
                throw ApiException::rule('CONTRACT_INVALID', 'Une UE ne peut être à la fois obligatoire et optionnelle.', ['electives' => ['Doublon.']]);
            }
            $all = array_merge($data['unit_ids'], $electives);
            $known = TeachingUnit::query()->where('institution_id', $i)->where('curriculum_id', $class->curriculum_id)->whereIn('id', $all)->count();
            if ($known !== count($all)) {
                throw ApiException::rule('CONTRACT_INVALID', 'UE hors du programme du groupe.', ['unit_ids' => ['UE du programme de la cohorte uniquement.']]);
            }
            $programId = Curriculum::query()->whereKey($class->curriculum_id)->value('program_id');
            $campus = $this->localQuery(Campus::class)->whereKey($data['campus_id'])->where('status', 'active')->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Site inconnu.', ['campus_id' => ['Valeur inconnue.']]);
            if (! ProgramCampus::query()->where('institution_id', $i)->where('program_id', $programId)->where('campus_id', $campus->id)->where('status', 'active')->exists()) {
                throw ApiException::rule('CAMPUS_NOT_OFFERED', 'La formation n\'est pas offerte sur ce site.', ['campus_id' => ['Site non rattaché au programme.']]);
            }

            $approved = $data['administrative_status'] === 'validated';
            // Les révisions soumises antérieures sont remplacées ; l'approuvée reste effective jusqu'à la suivante.
            StudyContract::query()->where('institution_id', $i)->where('enrollment_id', $enrollment->id)
                ->whereIn('status', $approved ? ['submitted', 'approved'] : ['submitted'])
                ->update(['status' => 'replaced', 'updated_at' => now()]);
            $contract = StudyContract::query()->create([
                'institution_id' => $i, 'enrollment_id' => $enrollment->id, 'campus_id' => $campus->id,
                'administrative_status' => $data['administrative_status'], 'status' => $approved ? 'approved' : 'submitted',
                'revision' => (int) $data['revision'] + 1,
                'approved_by' => $approved ? $this->membershipId() : null, 'approved_at' => $approved ? now() : null,
            ]);
            foreach ($all as $unitId) {
                StudyContractUnit::query()->create(['institution_id' => $i, 'contract_id' => $contract->id, 'unit_id' => $unitId,
                    'kind' => in_array($unitId, $electives, true) ? 'elective' : 'required']);
            }
            if ($approved) {
                Outbox::emit('study_contract.approved', "study_contract.{$contract->id}", Recipients::enrollmentUsers($i, [$enrollment->id]),
                    'study_contract', $contract->id, $i);
            }
            Audit::record('study_contract.'.$contract->status, 'study_contract', $contract->id,
                ['enrollment_id' => $enrollment->id, 'revision' => $contract->revision, 'units' => count($all)], institutionId: $i);

            return $contract;
        });

        return new JsonResponse(['enrollment_id' => $contract->enrollment_id, 'contract_id' => $contract->id, 'status' => $contract->status, 'revision' => $contract->revision]);
    }

    /* ---------------------------------------------------------------- F-PAR-03 */

    public function transitions(Request $request, int $institution, string $id): JsonResponse
    {
        $student = $this->local(Student::class, $id);
        $query = $this->localQuery(EnrollmentTransition::class)->where('student_id', $student->id);

        return new JsonResponse(Paginator::cursor($query, $request, fn (EnrollmentTransition $t) => [
            'id' => $t->id, 'kind' => $t->kind, 'source_enrollment_id' => $t->source_enrollment_id, 'target_enrollment_id' => $t->target_enrollment_id,
            'effective_date' => $t->effective_date?->toDateString(), 'reason' => $t->reason, 'status' => $t->status, 'created_at' => $t->created_at,
        ]));
    }

    public function transition(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::TRANSITIONS)],
            'source_enrollment_id' => ['required', 'integer'],
            'target_class_id' => ['required_if:kind,reenrollment,internal_transfer', 'nullable', 'integer'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'evidence_file_id' => ['nullable', 'integer'],
        ]);
        FileStore::assertOwned($data['evidence_file_id'] ?? null, $request->user()->id, $this->institutionId(), 'evidence_file_id');
        $tz = config('app.timezone');
        if ($data['effective_date'] < CarbonImmutable::now($tz)->toDateString()) {
            // Rétroactivité interdite sans procédure de correction (F-PAR-03).
            throw ApiException::rule('RETROACTIVE_FORBIDDEN', 'Une transition ne peut pas être antidatée.', ['effective_date' => ['Date passée.']]);
        }

        $transition = DB::transaction(function () use ($data, $id) {
            $student = $this->local(Student::class, $id, true);
            $i = $student->institution_id;
            $source = $this->localQuery(Enrollment::class)->whereKey($data['source_enrollment_id'])->where('student_id', $student->id)->lockForUpdate()->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Inscription source inconnue.', ['source_enrollment_id' => ['Valeur inconnue.']]);
            $expected = ['interruption' => ['active'], 'resumption' => ['interrupted'], 'exit' => ['active', 'interrupted'],
                'internal_transfer' => ['active'], 'reenrollment' => ['active', 'completed']][$data['kind']];
            if (! in_array($source->status, $expected, true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Transition impossible depuis l\'état de l\'inscription.', ['source_enrollment_id' => ["État : {$source->status}."]]);
            }
            $target = null;
            switch ($data['kind']) {
                case 'interruption':
                    $source->status = 'interrupted';
                    break;
                case 'resumption':
                    $source->status = LocalScope::ENROLLMENT_ACTIVE;
                    break;
                case 'exit':
                    $source->status = 'closed';
                    $source->ends_on = $data['effective_date'];
                    break;
                default:
                    $class = $this->localQuery(ClassGroup::class)->whereKey($data['target_class_id'])->lockForUpdate()->first()
                        ?? throw ApiException::rule('INVALID_REFERENCE', 'Groupe cible inconnu.', ['target_class_id' => ['Valeur inconnue.']]);
                    $sourceYear = ClassGroup::query()->whereKey($source->class_id)->value('year_id');
                    if ($data['kind'] === 'internal_transfer' && (int) $class->year_id !== (int) $sourceYear) {
                        throw ApiException::rule('TRANSITION_INVALID', 'Un transfert interne reste dans la même année.', ['target_class_id' => ['Autre année académique.']]);
                    }
                    if ($data['kind'] === 'reenrollment') {
                        $from = AcademicYear::query()->find($sourceYear);
                        $to = AcademicYear::query()->find($class->year_id);
                        if ($to->starts_on <= $from->starts_on) {
                            throw ApiException::rule('TRANSITION_INVALID', 'La réinscription porte sur une année ultérieure.', ['target_class_id' => ['Année non postérieure.']]);
                        }
                    }
                    if ($source->status === LocalScope::ENROLLMENT_ACTIVE) {
                        $source->status = $data['kind'] === 'internal_transfer' ? 'transferred' : 'completed';
                        $source->ends_on = $data['effective_date'];
                    }
                    $source->save();
                    $target = Enrollments::open($student, $class, $data['effective_date'], $source->id);
            }
            $source->save();
            $transition = EnrollmentTransition::query()->create([
                'institution_id' => $i, 'student_id' => $student->id, 'source_enrollment_id' => $source->id, 'target_enrollment_id' => $target?->id,
                'kind' => $data['kind'], 'effective_date' => $data['effective_date'], 'reason' => $data['reason'],
                'evidence_file_id' => $data['evidence_file_id'] ?? null, 'actor_id' => $this->membershipId(), 'status' => 'applied',
            ]);
            if ($student->membership_id !== null) {
                Outbox::emit('enrollment.transition', "enrollment_transition.{$transition->id}", Recipients::memberships([$student->membership_id]),
                    'enrollment_transition', $transition->id, $i);
            }
            Audit::record('enrollment.transition', 'enrollment_transition', $transition->id, ['kind' => $data['kind'],
                'source_enrollment_id' => $source->id, 'target_enrollment_id' => $target?->id], $data['reason'], $i);

            return $transition;
        });

        return $this->created(['transition_id' => $transition->id, 'status' => $transition->status, 'target_enrollment_id' => $transition->target_enrollment_id]);
    }

    /* ---------------------------------------------------------------- F-PAR-04 */

    public function history(Request $request): JsonResponse
    {
        $request->validate(['year_id' => ['nullable', 'integer'], 'semester_id' => ['nullable', 'integer']]);
        $student = LocalScope::student($this->context()) ?? throw ApiException::notFound();
        $enrollments = Enrollment::query()->where('enrollments.institution_id', $student->institution_id)->where('student_id', $student->id)
            ->join('classes', 'classes.id', '=', 'enrollments.class_id')
            ->join('academic_years as y', 'y.id', '=', 'classes.year_id')
            ->when($request->query('year_id'), fn ($q, $y) => $q->where('classes.year_id', $y))
            ->orderBy('enrollments.starts_on')
            ->get(['enrollments.*', 'classes.code as class_code', 'classes.year_id', 'y.code as year_code']);
        $ids = $enrollments->pluck('id')->all();

        $contracts = StudyContract::query()->where('institution_id', $student->institution_id)->whereIn('enrollment_id', $ids)
            ->where('status', 'approved')->orderBy('enrollment_id')->get()->map(fn (StudyContract $c) => $this->presentContract($c))->all();
        $decisions = JuryDecision::query()->where('jury_decisions.institution_id', $student->institution_id)->whereIn('enrollment_id', $ids)
            ->where('jury_decisions.status', 'published')
            ->join('jury_sessions as j', 'j.id', '=', 'jury_decisions.jury_id')
            ->when($request->query('semester_id'), fn ($q, $s) => $q->where('j.semester_id', $s))
            ->get(['jury_decisions.*', 'j.semester_id', 'j.session_code', 'j.published_at', 'j.original_jury_id'])
            ->map(fn ($d) => ['decision_id' => $d->id, 'enrollment_id' => $d->enrollment_id, 'semester_id' => $d->semester_id,
                'session_code' => $d->session_code, 'decision_code' => $d->decision_code, 'credits_total' => (float) $d->credits_total,
                'rectification' => $d->original_jury_id !== null, 'published_at' => $d->published_at])->all();

        return new JsonResponse([
            'student_status' => $student->status,
            'enrollments' => $enrollments->map(fn ($e) => ['id' => $e->id, 'class_id' => $e->class_id, 'class_code' => $e->class_code,
                'year_id' => $e->year_id, 'year_code' => $e->year_code, 'starts_on' => $e->starts_on?->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(), 'status' => $e->status])->all(),
            'contracts' => $contracts,
            'published_decisions' => $decisions,
        ]);
    }

    /* ---------------------------------------------------------------- F-PAR-05 */

    public function complete(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision_id' => ['required', 'integer'],
            'completion_date' => ['required', 'date_format:Y-m-d'],
            'outcome' => ['required', Rule::in(['graduated', 'withdrawn', 'excluded'])],
            'alumni_access' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $student = DB::transaction(function () use ($data, $id) {
            $student = $this->local(Student::class, $id, true);
            $i = $student->institution_id;
            // T-PAR-05 : aucune clôture sans décision de jury publiée pour ce dossier.
            $decision = JuryDecision::query()->where('jury_decisions.institution_id', $i)->whereKey($data['decision_id'])
                ->where('jury_decisions.status', 'published')
                ->whereIn('enrollment_id', Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)->select('id'))
                ->first() ?? throw ApiException::rule('DECISION_NOT_PUBLISHED', 'Décision de jury publiée requise.', ['decision_id' => ['Décision inconnue ou non publiée.']]);
            if (StudentCompletion::query()->where('institution_id', $i)->where('decision_id', $decision->id)->exists()) {
                throw ApiException::conflict('ALREADY_COMPLETED', 'Cette décision a déjà servi à une clôture.');
            }
            Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)
                ->whereIn('status', [LocalScope::ENROLLMENT_ACTIVE, 'interrupted'])
                ->update(['status' => 'completed', 'ends_on' => $data['completion_date'], 'updated_at' => now()]);
            StudentCompletion::query()->create(['institution_id' => $i, 'student_id' => $student->id, 'decision_id' => $decision->id,
                'completion_date' => $data['completion_date'], 'outcome' => $data['outcome'], 'alumni_access' => $data['alumni_access'],
                'actor_id' => $this->membershipId(), 'reason' => $data['reason']]);
            // Exclusion ou abandon ne devient pas diplomation : seul l'outcome déclaré est enregistré.
            $student->status = $data['alumni_access'] ? 'alumni' : 'withdrawn';
            $student->save();
            Audit::record('student.completed', 'student', $student->id, ['decision_id' => $decision->id, 'outcome' => $data['outcome']], $data['reason'], $i);

            return $student;
        });

        return new JsonResponse(['student_id' => $student->id, 'status' => $student->status, 'revision' => Revision::stamp($student)]);
    }

    private function presentContract(StudyContract $c): array
    {
        $units = StudyContractUnit::query()->where('study_contract_units.institution_id', $c->institution_id)->where('contract_id', $c->id)
            ->join('teaching_units as tu', 'tu.id', '=', 'study_contract_units.unit_id')
            ->orderBy('tu.code')->get(['tu.id', 'tu.code', 'tu.name', 'tu.semester_number', 'study_contract_units.kind']);

        return ['id' => $c->id, 'enrollment_id' => $c->enrollment_id, 'campus_id' => $c->campus_id, 'administrative_status' => $c->administrative_status,
            'status' => $c->status, 'revision' => $c->revision, 'approved_at' => $c->approved_at,
            'units' => $units->map(fn ($u) => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'semester_number' => $u->semester_number, 'kind' => $u->kind])->all()];
    }
}
