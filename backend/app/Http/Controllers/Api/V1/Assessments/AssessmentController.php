<?php

namespace App\Http\Controllers\Api\V1\Assessments;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Assessment;
use App\Models\CourseAssignment;
use App\Models\GradeBatch;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Schedule;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F-EXA-01 à F-EXA-03 : évaluations (barème > 0, poids > 0), quiz en ligne et tentatives.
 * Les réponses correctes restent côté serveur (T-EXA-02) ; le serveur tranche l'échéance ;
 * une tentative rejouée retourne la même soumission ; aucune note finale sans NOT-02 (T-EXA-03).
 */
class AssessmentController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $ctx = $this->context();
        $query = $this->localQuery(Assessment::class)
            ->when($request->query('assignment_id'), fn ($q, $a) => $q->where('assignment_id', (int) $a))
            ->when(! $ctx->can('assignment.manage'), fn ($q) => $q->whereIn('assignment_id', LocalScope::teacherAssignmentIds($ctx)))
            ->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Assessment $a) => $this->present($a)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'assignment_id' => ['required', 'integer'],
            'schedule_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:191'],
            'max_score' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'session' => ['required', 'string', 'max:32'],
            'mode' => ['required', 'in:written,oral,practical,online'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        $assessment = DB::transaction(function () use ($data) {
            $assignment = $this->manageableAssignment((int) $data['assignment_id']);
            if (isset($data['schedule_id']) && ! $this->localQuery(Schedule::class)->whereKey($data['schedule_id'])
                ->where('assignment_id', $assignment->id)->where('status', '<>', 'cancelled')->exists()) {
                throw ApiException::rule('INVALID_REFERENCE', 'Séance inconnue pour cette affectation.', ['schedule_id' => ['Valeur inconnue.']]);
            }
            $assessment = Assessment::query()->create([
                'institution_id' => $this->institutionId(), 'assignment_id' => $assignment->id, 'schedule_id' => $data['schedule_id'] ?? null,
                'title' => $data['title'], 'max_score' => $data['max_score'], 'weight' => $data['weight'], 'session' => $data['session'],
                'mode' => $data['mode'], 'status' => 'draft',
                'opens_at' => isset($data['opens_at']) ? CarbonImmutable::parse($data['opens_at'])->utc() : null,
                'closes_at' => isset($data['closes_at']) ? CarbonImmutable::parse($data['closes_at'])->utc() : null,
                'duration_minutes' => $data['duration_minutes'] ?? null,
            ]);
            // Un lot de notes par évaluation (UQ institution, assessment).
            GradeBatch::query()->create(['institution_id' => $assessment->institution_id, 'assessment_id' => $assessment->id, 'status' => 'draft', 'revision' => 1]);
            Audit::record('assessment.created', 'assessment', $assessment->id, [], institutionId: $assessment->institution_id);

            return $assessment;
        });

        return $this->created(['assessment_id' => $assessment->id, 'status' => $assessment->status, 'revision' => Revision::stamp($assessment)]);
    }

    /** F-EXA-02 : questions et clés de réponse côté serveur ; modification impossible après la première tentative. */
    public function putQuestions(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'questions' => ['required', 'array', 'min:1', 'max:200'],
            'questions.*.kind' => ['required', 'in:single,multiple,open'],
            'questions.*.prompt' => ['required', 'string', 'max:5000'],
            'questions.*.options' => ['required_unless:questions.*.kind,open', 'nullable', 'array', 'max:20'],
            'questions.*.options.*' => ['string', 'max:500'],
            'questions.*.answer_key' => ['required_unless:questions.*.kind,open', 'nullable', 'array'],
            'questions.*.answer_key.*' => ['integer', 'min:0'],
            'questions.*.points' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        $assessment = DB::transaction(function () use ($data, $id) {
            /** @var Assessment $assessment */
            $assessment = $this->local(Assessment::class, $id, lock: true);
            $this->manageableAssignment($assessment->assignment_id);
            Revision::checkStamp($assessment, $data['revision']);
            if ($assessment->mode !== 'online') {
                throw ApiException::rule('NOT_ONLINE', 'Seule une évaluation en ligne comporte des questions.');
            }
            if (QuizAttempt::query()->where('institution_id', $assessment->institution_id)->where('assessment_id', $assessment->id)->exists()) {
                throw ApiException::conflict('ATTEMPTS_EXIST', 'Des tentatives existent : la modification relève de la procédure de correction.');
            }
            $total = array_sum(array_column($data['questions'], 'points'));
            if (abs($total - (float) $assessment->max_score) > 0.0005) {
                throw ApiException::rule('POINTS_MISMATCH', 'La somme des points doit égaler le barème.', ['questions' => ["Total {$total} ≠ barème ".(float) $assessment->max_score.'.']]);
            }
            QuizQuestion::query()->where('institution_id', $assessment->institution_id)->where('assessment_id', $assessment->id)->delete();
            foreach ($data['questions'] as $n => $q) {
                foreach ($q['answer_key'] ?? [] as $k) {
                    if ($k >= count($q['options'] ?? [])) {
                        throw ApiException::rule('ANSWER_KEY_INVALID', 'Clé de réponse hors des options.', ["questions.{$n}.answer_key" => ['Option inexistante.']]);
                    }
                }
                QuizQuestion::query()->create([
                    'institution_id' => $assessment->institution_id, 'assessment_id' => $assessment->id, 'position' => $n + 1,
                    'kind' => $q['kind'], 'prompt' => $q['prompt'], 'options' => $q['options'] ?? null,
                    'answer_key' => $q['answer_key'] ?? null, 'points' => $q['points'],
                ]);
            }
            $assessment->touch();

            return $assessment;
        });

        return new JsonResponse(['assessment_id' => $assessment->id, 'revision' => Revision::stamp($assessment)]);
    }

    public function publish(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $assessment = DB::transaction(function () use ($data, $id) {
            /** @var Assessment $assessment */
            $assessment = $this->local(Assessment::class, $id, lock: true);
            $this->manageableAssignment($assessment->assignment_id);
            Revision::checkStamp($assessment, $data['revision']);
            if ($assessment->status !== 'draft') {
                throw ApiException::conflict('INVALID_STATE', 'Évaluation déjà publiée.');
            }
            if ($assessment->mode === 'online') {
                $hasQuestions = QuizQuestion::query()->where('institution_id', $assessment->institution_id)->where('assessment_id', $assessment->id)->exists();
                if (! $hasQuestions || $assessment->opens_at === null || $assessment->closes_at === null || $assessment->duration_minutes === null) {
                    throw ApiException::rule('QUIZ_INCOMPLETE', 'Un quiz exige des questions, une période et une durée.');
                }
            }
            $assessment->status = 'published';
            $assessment->save();
            Audit::record('assessment.published', 'assessment', $assessment->id, [], institutionId: $assessment->institution_id);

            return $assessment;
        });

        return new JsonResponse(['status' => $assessment->status, 'revision' => Revision::stamp($assessment)]);
    }

    /** F-EXA-03 : démarrer une tentative (rejouable : la tentative existante est renvoyée). */
    public function startAttempt(Request $request, int $institution, string $id): JsonResponse
    {
        $request->validate(['client_key' => ['required', 'string', 'max:64']]);
        [$attempt, $created] = DB::transaction(function () use ($id) {
            /** @var Assessment $assessment */
            $assessment = $this->local(Assessment::class, $id);
            $assignment = CourseAssignment::query()->find($assessment->assignment_id);
            $enrollment = LocalScope::enrollmentForAssignment($this->context(), $assignment);
            if ($enrollment === null || $assessment->status !== 'published' || $assessment->mode !== 'online') {
                throw ApiException::notFound();
            }
            $existing = QuizAttempt::query()->where('institution_id', $assessment->institution_id)->where('assessment_id', $assessment->id)
                ->where('enrollment_id', $enrollment->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return [$existing, false];
            }
            $now = CarbonImmutable::now();
            if ($now < $assessment->opens_at || $now >= $assessment->closes_at) {
                throw ApiException::rule('OUTSIDE_WINDOW', 'La tentative est hors de la période autorisée.');
            }
            $deadline = min($now->addMinutes($assessment->duration_minutes), $assessment->closes_at);

            return [QuizAttempt::query()->create([
                'institution_id' => $assessment->institution_id, 'assessment_id' => $assessment->id, 'enrollment_id' => $enrollment->id,
                'started_at' => $now, 'deadline_at' => $deadline, 'status' => 'in_progress',
            ]), true];
        });
        $questions = QuizQuestion::query()->where('institution_id', $attempt->institution_id)->where('assessment_id', $attempt->assessment_id)
            ->orderBy('position')->get()->map(fn (QuizQuestion $q) => [
                'id' => $q->id, 'position' => $q->position, 'kind' => $q->kind, 'prompt' => $q->prompt, 'options' => $q->options, 'points' => (float) $q->points,
            ]); // answer_key jamais transmis

        return new JsonResponse([
            'attempt_id' => $attempt->id, 'status' => $attempt->status, 'started_at' => $attempt->started_at,
            'deadline_at' => $attempt->deadline_at, 'revision' => Revision::stamp($attempt), 'questions' => $questions->all(),
        ], $created ? 201 : 200);
    }

    public function submitAttempt(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'answers' => ['present', 'array', 'max:200'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.choices' => ['nullable', 'array'],
            'answers.*.choices.*' => ['integer', 'min:0'],
            'answers.*.text' => ['nullable', 'string', 'max:20000'],
        ]);
        $attempt = DB::transaction(function () use ($data, $id) {
            /** @var QuizAttempt $attempt */
            $attempt = $this->local(QuizAttempt::class, $id, lock: true);
            $student = LocalScope::student($this->context());
            if ($student === null || ! DB::table('enrollments')->where('id', $attempt->enrollment_id)->where('student_id', $student->id)->exists()) {
                throw ApiException::notFound();
            }
            if ($attempt->status === 'submitted') {
                return $attempt; // requête rejouée : même soumission
            }
            Revision::checkStamp($attempt, $data['revision']);
            if (now() > $attempt->deadline_at) {
                $attempt->update(['status' => 'expired']);
                throw ApiException::rule('DEADLINE_PASSED', 'L\'échéance de la tentative est dépassée.');
            }
            $questions = QuizQuestion::query()->where('institution_id', $attempt->institution_id)->where('assessment_id', $attempt->assessment_id)->get()->keyBy('id');
            $total = 0.0;
            $complete = true;
            foreach ($data['answers'] as $n => $a) {
                $q = $questions->get($a['question_id']) ?? throw ApiException::rule('INVALID_REFERENCE', 'Question inconnue.', ["answers.{$n}.question_id" => ['Valeur inconnue.']]);
                $score = null;
                if ($q->kind !== 'open') {
                    $given = array_values(array_unique($a['choices'] ?? []));
                    sort($given);
                    $key = $q->answer_key ?? [];
                    sort($key);
                    $score = $given === $key ? (float) $q->points : 0.0;
                    $total += $score;
                }
                QuizAnswer::query()->create([
                    'institution_id' => $attempt->institution_id, 'attempt_id' => $attempt->id, 'question_id' => $q->id,
                    'answer_data' => ['choices' => $a['choices'] ?? null, 'text' => $a['text'] ?? null], 'score' => $score,
                ]);
            }
            if ($questions->contains(fn ($q) => $q->kind === 'open')) {
                $complete = false; // réponses ouvertes à évaluer par l'enseignant
            }
            $attempt->fill(['status' => 'submitted', 'submitted_at' => now(), 'score' => $complete ? $total : null])->save();

            return $attempt;
        });

        return new JsonResponse(['receipt' => ['attempt_id' => $attempt->id, 'submitted_at' => $attempt->submitted_at], 'status' => $attempt->status]);
    }

    private function manageableAssignment(int $assignmentId): CourseAssignment
    {
        $ctx = $this->context();
        $assignment = $ctx->can('assignment.manage')
            ? $this->localQuery(CourseAssignment::class)->whereKey($assignmentId)->where('status', LocalScope::ASSIGNMENT_ACTIVE)->first()
            : LocalScope::assignedTeacherAssignment($ctx, $assignmentId);

        return $assignment ?? throw ApiException::notFound();
    }

    private function present(Assessment $a): array
    {
        return [
            'id' => $a->id, 'assignment_id' => $a->assignment_id, 'schedule_id' => $a->schedule_id, 'title' => $a->title,
            'max_score' => (float) $a->max_score, 'weight' => (float) $a->weight, 'session' => $a->session, 'mode' => $a->mode,
            'status' => $a->status, 'opens_at' => $a->opens_at, 'closes_at' => $a->closes_at, 'duration_minutes' => $a->duration_minutes,
            'batch_id' => GradeBatch::query()->where('institution_id', $a->institution_id)->where('assessment_id', $a->id)->value('id'),
            'revision' => Revision::stamp($a),
        ];
    }
}
