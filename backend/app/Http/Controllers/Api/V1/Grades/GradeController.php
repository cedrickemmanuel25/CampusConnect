<?php

namespace App\Http\Controllers\Api\V1\Grades;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Grading\ResultPublisher;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Assessment;
use App\Models\ClassGroup;
use App\Models\CourseAssignment;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeBatch;
use App\Models\GradeCorrection;
use App\Models\GradingRule;
use App\Models\ResultPublication;
use App\Models\Semester;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * F-NOT-01 à F-NOT-04 (§10.3, §10.4) : lot brouillon → soumis → validé → publié ; retour motivé
 * avant publication ; correction d'une note publiée par demande validée par une personne distincte.
 * Barème contrôlé côté serveur ; une absence n'est jamais assimilée à zéro sans règle.
 */
class GradeController extends ApiController
{
    public const ABSENCE = ['none', 'absent', 'exempt', 'missing'];

    public function index(Request $request): JsonResponse
    {
        $ctx = $this->context();
        $query = $this->localQuery(GradeBatch::class)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when(! $ctx->can('grades.validate') && ! $ctx->can('grades.publish'), fn ($q) => $q->whereIn('assessment_id',
                Assessment::query()->where('institution_id', $this->institutionId())->whereIn('assignment_id', LocalScope::teacherAssignmentIds($ctx))->select('id')))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (GradeBatch $b) => $this->summary($b)));
    }

    public function show(int $institution, string $id): JsonResponse
    {
        [$batch, $assessment] = $this->batchForReader($id);

        return new JsonResponse($this->summary($batch) + [
            'assessment' => ['id' => $assessment->id, 'title' => $assessment->title, 'max_score' => (float) $assessment->max_score],
            'grades' => Grade::query()->where('institution_id', $batch->institution_id)->where('batch_id', $batch->id)->orderBy('enrollment_id')->get()
                ->map(fn (Grade $g) => ['id' => $g->id, 'enrollment_id' => $g->enrollment_id, 'score' => $g->score === null ? null : (float) $g->score,
                    'absence_status' => $g->absence_status, 'revision' => $g->revision])->all(),
            'eligible_enrollment_ids' => $this->eligible($assessment)->pluck('id')->all(),
        ]);
    }

    /** F-NOT-01 : saisie en brouillon par l'enseignant affecté ; inscrits éligibles et barème contrôlés. */
    public function saveGrades(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'items.*.score' => ['nullable', 'numeric', 'min:0'],
            'items.*.absence_status' => ['required', 'in:'.implode(',', self::ABSENCE)],
        ]);

        $batch = DB::transaction(function () use ($data, $id) {
            [$batch, $assessment] = $this->batchForTeacher($id, lock: true);
            Revision::check($batch, $data['revision']);
            if ($batch->status !== 'draft') {
                throw ApiException::conflict('BATCH_LOCKED', 'Un lot soumis n\'est plus modifiable sans retour autorisé.');
            }
            if ($assessment->status !== 'published') {
                throw ApiException::rule('ASSESSMENT_NOT_OPEN', 'L\'évaluation n\'est pas encore ouverte à la saisie.');
            }
            $eligible = $this->eligible($assessment)->keyBy('id');
            $fields = [];
            foreach ($data['items'] as $n => $item) {
                if (! $eligible->has($item['enrollment_id'])) {
                    $fields["items.{$n}.enrollment_id"] = ['Étudiant non éligible pour cette évaluation.'];
                }
                $score = $item['score'] ?? null;
                if ($item['absence_status'] === 'none' && $score === null) {
                    $fields["items.{$n}.score"] = ['Note requise sans statut d\'absence.'];
                }
                if ($item['absence_status'] !== 'none' && $score !== null) {
                    $fields["items.{$n}.score"] = ['Aucune note avec un statut d\'absence.'];
                }
                if ($score !== null && (float) $score > (float) $assessment->max_score) {
                    $fields["items.{$n}.score"] = ['Note supérieure au barème ('.(float) $assessment->max_score.').'];
                }
            }
            if ($fields !== []) {
                throw ApiException::rule('GRADES_INVALID', 'Certaines notes sont invalides.', $fields);
            }
            foreach ($data['items'] as $item) {
                $grade = Grade::query()->where('institution_id', $batch->institution_id)->where('batch_id', $batch->id)
                    ->where('enrollment_id', $item['enrollment_id'])->lockForUpdate()->first();
                $values = ['score' => $item['score'] ?? null, 'absence_status' => $item['absence_status'], 'entered_by' => $this->membershipId()];
                if ($grade === null) {
                    Grade::query()->create(['institution_id' => $batch->institution_id, 'batch_id' => $batch->id,
                        'enrollment_id' => $item['enrollment_id'], 'revision' => 1] + $values);
                } elseif ((string) $grade->score !== (string) $values['score'] || $grade->absence_status !== $values['absence_status']) {
                    $grade->fill($values);
                    Revision::bump($grade);
                    $grade->save();
                }
            }
            Revision::bump($batch);
            $batch->save();

            return $batch;
        });

        return new JsonResponse(['batch' => $this->summary($batch), 'revision' => $batch->revision]);
    }

    /** F-NOT-01 : soumission d'un lot complet (chaque inscrit éligible a une note ou un statut). */
    public function submit(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $batch = DB::transaction(function () use ($data, $id) {
            [$batch, $assessment] = $this->batchForTeacher($id, lock: true);
            Revision::check($batch, $data['revision']);
            if ($batch->status !== 'draft') {
                throw ApiException::conflict('INVALID_STATE', 'Seul un lot brouillon peut être soumis.');
            }
            $graded = Grade::query()->where('institution_id', $batch->institution_id)->where('batch_id', $batch->id)->pluck('enrollment_id')->all();
            $missing = $this->eligible($assessment)->pluck('id')->diff($graded)->values()->all();
            if ($missing !== []) {
                throw ApiException::rule('BATCH_INCOMPLETE', 'Renseignez une note ou un statut pour chaque inscrit.', ['enrollment_ids' => array_map('strval', $missing)]);
            }
            $batch->fill(['status' => 'submitted', 'submitted_by' => $this->membershipId()]);
            Revision::bump($batch);
            $batch->save();
            Audit::record('grades.batch.submitted', 'grade_batch', $batch->id, [], institutionId: $batch->institution_id);

            return $batch;
        });

        return new JsonResponse(['status' => $batch->status, 'revision' => $batch->revision]);
    }

    /** F-NOT-02 : validation par un responsable distinct de l'auteur, ou retour motivé en brouillon. */
    public function validateBatch(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'decision' => ['required', 'in:approve,return'],
            'reason' => ['required_if:decision,return', 'nullable', 'string', 'max:2000'],
        ]);
        $batch = DB::transaction(function () use ($data, $id) {
            /** @var GradeBatch $batch */
            $batch = $this->local(GradeBatch::class, $id, lock: true);
            Revision::check($batch, $data['revision']);
            if ($batch->status !== 'submitted') {
                throw ApiException::conflict('INVALID_STATE', 'Seul un lot soumis peut être validé ou renvoyé.');
            }
            if ($batch->submitted_by === $this->membershipId()) {
                throw ApiException::forbidden('La validation exige une personne distincte de l\'auteur.', 'DISTINCT_VALIDATOR_REQUIRED');
            }
            if ($data['decision'] === 'approve') {
                $batch->fill(['status' => 'validated', 'validated_by' => $this->membershipId(), 'validated_at' => now()]);
            } else {
                $batch->fill(['status' => 'draft', 'submitted_by' => null]);
            }
            Revision::bump($batch);
            $batch->save();
            Audit::record('grades.batch.'.($data['decision'] === 'approve' ? 'validated' : 'returned'), 'grade_batch', $batch->id, [], $data['reason'] ?? null, $batch->institution_id);

            return $batch;
        });

        return new JsonResponse(['status' => $batch->status, 'revision' => $batch->revision]);
    }

    /** F-NOT-02 : publication d'un lot validé avec une règle approuvée ; résultats et outbox dans la même transaction. */
    public function publish(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer'], 'grading_rule_id' => ['required', 'integer']]);
        $result = DB::transaction(function () use ($data, $id) {
            /** @var GradeBatch $batch */
            $batch = $this->local(GradeBatch::class, $id, lock: true);
            Revision::check($batch, $data['revision']);
            if ($batch->status !== 'validated') {
                throw ApiException::conflict('INVALID_STATE', 'Seul un lot validé peut être publié.');
            }
            $assessment = Assessment::query()->find($batch->assessment_id);
            $assignment = CourseAssignment::query()->find($assessment->assignment_id);
            $class = ClassGroup::query()->find($assignment->class_id);
            $rule = $this->localQuery(GradingRule::class)->whereKey($data['grading_rule_id'])->where('status', 'approved')
                ->where('curriculum_id', $class->curriculum_id)->first()
                ?? throw ApiException::rule('RULE_NOT_APPROVED', 'Une règle de calcul approuvée pour ce programme est requise.', ['grading_rule_id' => ['Règle inconnue ou non approuvée.']]);

            $batch->fill(['status' => 'published', 'published_at' => now()]);
            Revision::bump($batch);
            $batch->save();

            $enrollmentIds = Grade::query()->where('institution_id', $batch->institution_id)->where('batch_id', $batch->id)->pluck('enrollment_id');
            $publications = [];
            foreach (Enrollment::query()->whereIn('id', $enrollmentIds)->get() as $enrollment) {
                $publications[] = ResultPublisher::publish($enrollment, $assignment->semester_id, $rule, $this->membershipId())->id;
            }
            Audit::record('grades.batch.published', 'grade_batch', $batch->id, ['rule_id' => $rule->id, 'publications' => count($publications)], institutionId: $batch->institution_id);
            Outbox::emit('grades.published', "grade_batch.{$batch->id}.published", Recipients::enrollmentUsers($batch->institution_id, $enrollmentIds->all()),
                'grade_batch', $batch->id, $batch->institution_id);

            return ['batch' => $batch, 'publications' => $publications];
        });

        return new JsonResponse([
            'publication_id' => $result['batch']->id, 'status' => $result['batch']->status, 'revision' => $result['batch']->revision,
            'published_at' => $result['batch']->published_at, 'result_publication_ids' => $result['publications'],
        ]);
    }

    /** F-NOT-03 : demande de correction d'une note publiée, sans modifier la valeur visible. */
    public function requestCorrection(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'new_score' => ['nullable', 'numeric', 'min:0'],
            'new_absence' => ['required', 'in:'.implode(',', self::ABSENCE)],
            'reason' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);
        $correction = DB::transaction(function () use ($data, $id) {
            /** @var Grade $grade */
            $grade = $this->local(Grade::class, $id, lock: true);
            $batch = GradeBatch::query()->find($grade->batch_id);
            $assessment = Assessment::query()->find($batch->assessment_id);
            if (LocalScope::assignedTeacherAssignment($this->context(), $assessment->assignment_id) === null) {
                throw ApiException::notFound();
            }
            Revision::check($grade, $data['revision']);
            if ($batch->status !== 'published') {
                throw ApiException::conflict('INVALID_STATE', 'Seule une note publiée fait l\'objet d\'une correction.');
            }
            $this->assertValue($data['new_score'] ?? null, $data['new_absence'], $assessment, 'new_score');
            if (GradeCorrection::query()->where('institution_id', $grade->institution_id)->where('grade_id', $grade->id)->where('status', 'pending')->exists()) {
                throw ApiException::conflict('CORRECTION_PENDING', 'Une correction est déjà en attente pour cette note.');
            }
            $correction = GradeCorrection::query()->create([
                'institution_id' => $grade->institution_id, 'grade_id' => $grade->id, 'requested_by' => $this->membershipId(),
                'old_score' => $grade->score, 'new_score' => $data['new_score'] ?? null, 'old_absence' => $grade->absence_status,
                'new_absence' => $data['new_absence'], 'reason' => $data['reason'], 'status' => 'pending',
            ]);
            Audit::record('grades.correction.requested', 'grade_correction', $correction->id, ['grade_id' => $grade->id], $data['reason'], $grade->institution_id);

            return $correction;
        });

        return $this->created(['correction_id' => $correction->id, 'status' => $correction->status, 'revision' => Revision::stamp($correction)]);
    }

    public function corrections(Request $request): JsonResponse
    {
        $query = $this->localQuery(GradeCorrection::class)->where('status', $request->query('status', 'pending'))->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (GradeCorrection $c) => [
            'id' => $c->id, 'grade_id' => $c->grade_id, 'old_score' => $c->old_score === null ? null : (float) $c->old_score,
            'new_score' => $c->new_score === null ? null : (float) $c->new_score, 'old_absence' => $c->old_absence,
            'new_absence' => $c->new_absence, 'reason' => $c->reason, 'status' => $c->status, 'revision' => Revision::stamp($c),
        ]));
    }

    /** F-NOT-03 : décision par un validateur distinct ; accord → note, révision, relevé et notification. */
    public function decideCorrection(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,refuse'],
            'reason' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);
        $correction = DB::transaction(function () use ($data, $id) {
            /** @var GradeCorrection $correction */
            $correction = $this->local(GradeCorrection::class, $id, lock: true);
            Revision::checkStamp($correction, $data['revision']);
            if ($correction->status !== 'pending') {
                throw ApiException::conflict('INVALID_STATE', 'Cette correction a déjà été décidée.');
            }
            if ($correction->requested_by === $this->membershipId()) {
                throw ApiException::forbidden('L\'auteur ne valide pas seul sa correction.', 'DISTINCT_VALIDATOR_REQUIRED');
            }
            $correction->fill(['status' => $data['decision'] === 'approve' ? 'approved' : 'refused', 'decided_by' => $this->membershipId(), 'decided_at' => now()]);
            $correction->save();

            if ($data['decision'] === 'approve') {
                $grade = Grade::query()->lockForUpdate()->find($correction->grade_id);
                $grade->fill(['score' => $correction->new_score, 'absence_status' => $correction->new_absence]);
                Revision::bump($grade);
                $grade->save();
                // Nouvelle révision du relevé pour chaque semestre déjà publié de l'inscription.
                $last = ResultPublication::query()->where('institution_id', $grade->institution_id)->where('enrollment_id', $grade->enrollment_id)
                    ->orderByDesc('revision')->get()->unique('semester_id');
                foreach ($last as $publication) {
                    ResultPublisher::publish(Enrollment::query()->find($grade->enrollment_id), $publication->semester_id,
                        GradingRule::query()->find($publication->rule_id), $this->membershipId());
                }
                Outbox::emit('grades.corrected', "grade.{$grade->id}.r{$grade->revision}", Recipients::enrollmentUsers($grade->institution_id, [$grade->enrollment_id]),
                    'grade', $grade->id, $grade->institution_id);
            }
            Audit::record('grades.correction.'.$correction->status, 'grade_correction', $correction->id, [], $data['reason'], $correction->institution_id);

            return $correction;
        });

        return new JsonResponse(['status' => $correction->status, 'revision' => Revision::stamp($correction)]);
    }

    /** F-NOT-04 : publications de l'étudiant du contexte (jamais de brouillon), dernière révision par semestre. */
    public function myResults(Request $request): JsonResponse
    {
        $request->validate(['year_id' => ['nullable', 'integer'], 'semester_id' => ['nullable', 'integer']]);
        $student = LocalScope::student($this->context());
        if ($student === null) {
            return new JsonResponse(['publications' => []]);
        }
        $enrollmentIds = Enrollment::query()->where('institution_id', $student->institution_id)->where('student_id', $student->id)->pluck('id');
        $semesters = $this->localQuery(Semester::class)
            ->when($request->query('year_id'), fn ($q, $y) => $q->where('year_id', (int) $y))
            ->when($request->query('semester_id'), fn ($q, $s) => $q->whereKey((int) $s))->pluck('code', 'id');
        $publications = ResultPublication::query()->where('institution_id', $student->institution_id)
            ->whereIn('enrollment_id', $enrollmentIds)->whereIn('semester_id', $semesters->keys())
            ->orderByDesc('revision')->get()->unique(fn ($p) => $p->enrollment_id.'-'.$p->semester_id)->values();

        return new JsonResponse(['publications' => $publications->map(fn (ResultPublication $p) => [
            'id' => $p->id, 'enrollment_id' => $p->enrollment_id, 'semester_id' => $p->semester_id, 'semester_code' => $semesters[$p->semester_id] ?? null,
            'revision' => $p->revision, 'published_at' => $p->published_at, 'results' => $p->result_data,
        ])->all()]);
    }

    private function summary(GradeBatch $b): array
    {
        return ['id' => $b->id, 'assessment_id' => $b->assessment_id, 'status' => $b->status, 'revision' => $b->revision,
            'validated_at' => $b->validated_at, 'published_at' => $b->published_at];
    }

    /** @return array{0: GradeBatch, 1: Assessment} lot de l'enseignant affecté (404 sinon, T-ORG-03) */
    private function batchForTeacher(string $id, bool $lock = false): array
    {
        /** @var GradeBatch $batch */
        $batch = $this->local(GradeBatch::class, $id, $lock);
        $assessment = Assessment::query()->find($batch->assessment_id);
        if (LocalScope::assignedTeacherAssignment($this->context(), $assessment->assignment_id) === null) {
            throw ApiException::notFound();
        }

        return [$batch, $assessment];
    }

    private function batchForReader(string $id): array
    {
        $ctx = $this->context();
        if ($ctx->can('grades.validate') || $ctx->can('grades.publish')) {
            $batch = $this->local(GradeBatch::class, $id);

            return [$batch, Assessment::query()->find($batch->assessment_id)];
        }

        return $this->batchForTeacher($id);
    }

    /** @return Collection<int, Enrollment> inscriptions éligibles : actives, groupe et UE compatibles */
    private function eligible(Assessment $assessment): Collection
    {
        $assignment = CourseAssignment::query()->find($assessment->assignment_id);

        return Enrollment::query()->where('institution_id', $assessment->institution_id)->where('class_id', $assignment->class_id)
            ->where('status', LocalScope::ENROLLMENT_ACTIVE)->get()
            ->filter(fn (Enrollment $e) => LocalScope::enrollmentCoversSubject($e, $assignment->curriculum_subject_id))->values();
    }

    private function assertValue(mixed $score, string $absence, Assessment $assessment, string $field): void
    {
        if ($absence === 'none' && $score === null) {
            throw ApiException::rule('GRADES_INVALID', 'Note requise sans statut d\'absence.', [$field => ['Note requise.']]);
        }
        if ($absence !== 'none' && $score !== null) {
            throw ApiException::rule('GRADES_INVALID', 'Aucune note avec un statut d\'absence.', [$field => ['Note interdite.']]);
        }
        if ($score !== null && (float) $score > (float) $assessment->max_score) {
            throw ApiException::rule('GRADES_INVALID', 'Note supérieure au barème.', [$field => ['Hors barème.']]);
        }
    }
}
