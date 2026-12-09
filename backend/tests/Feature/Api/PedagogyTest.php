<?php

namespace Tests\Feature\Api;

use App\Models\Classroom;
use App\Models\GradingRule;
use App\Models\Institution;
use App\Models\OutboxEvent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class PedagogyTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private Institution $inst;

    private object $a;

    private string $base;

    private $manager;

    private $teacherUser;

    private $teacher;

    private $assignment;

    private $studentUser;

    private $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Storage::fake('local');
        $this->inst = $this->institution();
        $this->a = $this->academic($this->inst);
        $this->base = "/api/v1/institutions/{$this->inst->id}";
        $this->manager = $this->user();
        $this->member($this->manager, $this->inst, 'pedagogy_manager');
        $this->teacherUser = $this->user();
        $this->teacher = $this->teacherProfile($this->member($this->teacherUser, $this->inst, 'teacher'));
        $this->assignment = $this->assignment($this->a, $this->teacher);
        $this->studentUser = $this->user();
        $student = $this->studentRecord($this->inst, $this->member($this->studentUser, $this->inst, 'student'));
        $this->enrollment = $this->enroll($student, $this->a);
    }

    private function room(string $code = 'A101'): Classroom
    {
        return Classroom::query()->create(['institution_id' => $this->inst->id, 'code' => $code, 'capacity' => 40, 'status' => 'active']);
    }

    public function test_schedule_conflicts_publication_and_calendar(): void
    {
        $room = $this->room();
        $other = $this->assignment((object) ['class' => $this->academic($this->inst)->class, 'cs' => $this->a->cs, 'semester' => $this->a->semester], $this->teacherProfile($this->member($this->user(), $this->inst, 'teacher')));
        $this->webLogin($this->manager, 'local', 'pedagogy_manager');
        $slot = ['starts_at' => '2026-10-05T08:00:00Z', 'ends_at' => '2026-10-05T10:00:00Z', 'type' => 'CM'];

        $id = $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $this->assignment->id, 'classroom_id' => $room->id] + $slot)
            ->assertCreated()->assertJsonPath('status', 'draft')->json('id');
        // Même salle, intervalle chevauchant → 409 SCHEDULE_CONFLICT (RG-05).
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $other->id, 'classroom_id' => $room->id,
            'starts_at' => '2026-10-05T09:00:00Z', 'ends_at' => '2026-10-05T11:00:00Z', 'type' => 'TD'])
            ->assertStatus(409)->assertJsonPath('error.code', 'SCHEDULE_CONFLICT')->assertJsonStructure(['error' => ['fields' => ['classroom_id']]]);
        // Intervalle semi-ouvert : [10h, 12h[ ne chevauche pas [8h, 10h[.
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $other->id, 'classroom_id' => $room->id,
            'starts_at' => '2026-10-05T10:00:00Z', 'ends_at' => '2026-10-05T12:00:00Z', 'type' => 'TD'])->assertCreated();
        // Même groupe, autre salle, même créneau → conflit de groupe et d'enseignant.
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $this->assignment->id, 'classroom_id' => $this->room('B2')->id] + $slot)
            ->assertStatus(409)->assertJsonStructure(['error' => ['fields' => ['teacher', 'class']]]);
        // Séance à distance sans salle mais avec lien https.
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $this->assignment->id, 'starts_at' => '2026-10-06T08:00:00Z',
            'ends_at' => '2026-10-06T09:00:00Z', 'type' => 'CM'])->assertStatus(422)->assertJsonPath('error.code', 'LOCATION_REQUIRED');

        // Brouillon invisible pour l'étudiant (T-EDT-03).
        $token = $this->nativeLogin($this->studentUser);
        $range = '?from=2026-10-01T00:00:00Z&to=2026-10-31T00:00:00Z';
        $this->native($token)->getJson("{$this->base}/me/schedules{$range}")->assertOk()->assertJsonCount(0, 'items');

        $this->web()->postJson("{$this->base}/schedules/{$id}/publish", ['revision' => 99])->assertStatus(409);
        $this->web()->postJson("{$this->base}/schedules/{$id}/publish", ['revision' => 1])->assertOk()->assertJsonPath('revision', 2);
        $this->assertSame(1, OutboxEvent::query()->where('event_key', "schedule.{$id}.v2")->count());
        $this->native($token)->getJson("{$this->base}/me/schedules{$range}")->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.status', 'published')->assertJsonPath('items.0.classroom_code', 'A101');

        // Annulation : distinguée, créneau libéré.
        $this->web()->postJson("{$this->base}/schedules/{$id}/cancel", ['revision' => 2, 'reason' => 'Grève'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->native($token)->getJson("{$this->base}/me/schedules{$range}")->assertJsonPath('items.0.status', 'cancelled');
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $this->assignment->id, 'classroom_id' => $room->id] + $slot)->assertCreated();
    }

    public function test_grade_cycle_with_reference_calculation_and_correction(): void
    {
        $rule = GradingRule::query()->create(['institution_id' => $this->inst->id, 'curriculum_id' => $this->a->curriculum->id, 'revision' => 1,
            'rule_data' => ['scale' => 20, 'absence' => 'block', 'unit_pass_threshold' => 10, 'compensation' => ['enabled' => false], 'rounding' => ['decimals' => 2, 'mode' => 'half_up']],
            'status' => 'approved']);
        $peer = $this->user();
        $peerStudent = $this->studentRecord($this->inst, $this->member($peer, $this->inst, 'student'));
        $outsider = $this->enroll($this->studentRecord($this->inst), $this->academic($this->inst));

        // Deux évaluations : contrôle 12/20 (poids 0,4) et examen 30/40 (poids 0,6) → 13,80 (§10.5).
        $this->webLogin($this->teacherUser, 'local', 'teacher');
        $batches = [];
        foreach ([['Contrôle', 20, 0.4], ['Examen', 40, 0.6]] as [$title, $max, $weight]) {
            $assessment = $this->web()->postJson("{$this->base}/assessments", ['assignment_id' => $this->assignment->id, 'title' => $title,
                'max_score' => $max, 'weight' => $weight, 'session' => 'normale', 'mode' => 'written'])->assertCreated()->json();
            $this->web()->postJson("{$this->base}/assessments/{$assessment['assessment_id']}/publish", ['revision' => $assessment['revision']])->assertOk();
            $batches[] = $this->web()->getJson("{$this->base}/assessments")->json('items.'.count($batches).'.batch_id');
        }
        $peerEnrollment = $this->enroll($peerStudent, $this->a);
        $grades = "{$this->base}/grade-batches/{$batches[0]}/grades";
        $this->web()->putJson($grades, ['revision' => 1, 'items' => [['enrollment_id' => $this->enrollment->id, 'score' => 21, 'absence_status' => 'none']]])
            ->assertStatus(422)->assertJsonPath('error.code', 'GRADES_INVALID'); // > barème (T-NOT-01)
        $this->web()->putJson($grades, ['revision' => 1, 'items' => [['enrollment_id' => $outsider->id, 'score' => 10, 'absence_status' => 'none']]])
            ->assertStatus(422);
        $this->web()->putJson($grades, ['revision' => 1, 'items' => [['enrollment_id' => $this->enrollment->id, 'score' => 12, 'absence_status' => 'none']]])
            ->assertOk()->assertJsonPath('revision', 2);
        $this->web()->postJson("{$this->base}/grade-batches/{$batches[0]}/submit", ['revision' => 2])
            ->assertStatus(422)->assertJsonPath('error.code', 'BATCH_INCOMPLETE'); // l'autre inscrit manque
        $this->web()->putJson($grades, ['revision' => 2, 'items' => [['enrollment_id' => $peerEnrollment->id, 'score' => null, 'absence_status' => 'missing']]])->assertOk();
        $this->web()->postJson("{$this->base}/grade-batches/{$batches[0]}/submit", ['revision' => 3])->assertOk()->assertJsonPath('status', 'submitted');
        $this->web()->putJson($grades, ['revision' => 4, 'items' => [['enrollment_id' => $this->enrollment->id, 'score' => 15, 'absence_status' => 'none']]])
            ->assertStatus(409)->assertJsonPath('error.code', 'BATCH_LOCKED');

        $this->web()->putJson("{$this->base}/grade-batches/{$batches[1]}/grades", ['revision' => 1, 'items' => [
            ['enrollment_id' => $this->enrollment->id, 'score' => 30, 'absence_status' => 'none'],
            ['enrollment_id' => $peerEnrollment->id, 'score' => 20, 'absence_status' => 'none'],
        ]])->assertOk();
        $this->web()->postJson("{$this->base}/grade-batches/{$batches[1]}/submit", ['revision' => 2])->assertOk();

        // Avant publication : rien pour l'étudiant (T-TAB-01 / T-NOT-02).
        $token = $this->nativeLogin($this->studentUser);
        $this->native($token)->getJson("{$this->base}/me/results")->assertOk()->assertJsonCount(0, 'publications');

        $this->webLogin($this->manager, 'local', 'pedagogy_manager');
        foreach ($batches as $batch) {
            $rev = $this->web()->getJson("{$this->base}/grade-batches/{$batch}")->assertOk()->assertJsonPath('status', 'submitted')->json('revision');
            $this->web()->postJson("{$this->base}/grade-batches/{$batch}/publish", ['revision' => $rev, 'grading_rule_id' => $rule->id])->assertStatus(409);
            $rev = $this->web()->postJson("{$this->base}/grade-batches/{$batch}/validate", ['revision' => $rev, 'decision' => 'approve'])->assertOk()->assertJsonPath('status', 'validated')->json('revision');
            $this->web()->postJson("{$this->base}/grade-batches/{$batch}/publish", ['revision' => $rev, 'grading_rule_id' => $rule->id])->assertOk()->assertJsonPath('status', 'published');
        }

        $results = $this->native($token)->getJson("{$this->base}/me/results")->assertOk()->assertJsonCount(1, 'publications')->json('publications.0');
        $this->assertSame(13.8, $results['results']['subjects'][0]['value']);
        $this->assertSame('ok', $results['results']['subjects'][0]['status']);
        $this->assertSame(2, $results['revision']);
        // Le pair a une donnée manquante : calcul bloqué, pas de zéro.
        $peerToken = $this->nativeLogin($peer);
        $this->native($peerToken)->getJson("{$this->base}/me/results")->assertJsonPath('publications.0.results.subjects.0.status', 'blocked');

        // F-NOT-03 : correction demandée par l'enseignant, validée par un tiers distinct.
        $gradeId = $results['results']['subjects'][0]['grades'][0]['grade_id'];
        $this->webLogin($this->teacherUser, 'local', 'teacher');
        $correction = $this->web()->postJson("{$this->base}/grades/{$gradeId}/corrections", ['new_score' => 16, 'new_absence' => 'none', 'reason' => 'Erreur de report', 'revision' => 1])
            ->assertCreated()->json();
        $this->native($token)->getJson("{$this->base}/me/results")->assertJsonPath('publications.0.results.subjects.0.value', 13.8);
        $this->webLogin($this->manager, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/grade-corrections/{$correction['correction_id']}/decision", ['decision' => 'approve', 'reason' => 'Justifié', 'revision' => $correction['revision']])
            ->assertOk()->assertJsonPath('status', 'approved');
        // (16/20 × 0,4 + 30/40 × 20 × 0,6) = 6,4 + 9 = 15,4 ; nouvelle révision du relevé.
        $this->native($token)->getJson("{$this->base}/me/results")->assertJsonPath('publications.0.results.subjects.0.value', 15.4)
            ->assertJsonPath('publications.0.revision', 3);
    }

    public function test_quiz_hides_answer_keys_and_replays_submission(): void
    {
        $this->webLogin($this->teacherUser, 'local', 'teacher');
        $quiz = $this->web()->postJson("{$this->base}/assessments", ['assignment_id' => $this->assignment->id, 'title' => 'Quiz', 'max_score' => 2,
            'weight' => 1, 'session' => 'normale', 'mode' => 'online', 'opens_at' => now()->subHour()->toIso8601String(),
            'closes_at' => now()->addHour()->toIso8601String(), 'duration_minutes' => 30])->assertCreated()->json();
        $rev = $this->web()->putJson("{$this->base}/assessments/{$quiz['assessment_id']}/questions", ['revision' => $quiz['revision'], 'questions' => [
            ['kind' => 'single', 'prompt' => '2 + 2 ?', 'options' => ['3', '4'], 'answer_key' => [1], 'points' => 1],
            ['kind' => 'multiple', 'prompt' => 'Nombres pairs ?', 'options' => ['1', '2', '4'], 'answer_key' => [1, 2], 'points' => 1],
        ]])->assertOk()->json('revision');
        $this->web()->postJson("{$this->base}/assessments/{$quiz['assessment_id']}/publish", ['revision' => $rev])->assertOk();

        $token = $this->nativeLogin($this->studentUser);
        $attempt = $this->native($token)->postJson("{$this->base}/assessments/{$quiz['assessment_id']}/attempts", ['client_key' => 'k1'])
            ->assertCreated()->assertJsonMissingPath('questions.0.answer_key')->json();
        $this->native($token)->postJson("{$this->base}/assessments/{$quiz['assessment_id']}/attempts", ['client_key' => 'k1'])
            ->assertOk()->assertJsonPath('attempt_id', $attempt['attempt_id']);
        $answers = ['revision' => $attempt['revision'], 'answers' => [
            ['question_id' => $attempt['questions'][0]['id'], 'choices' => [1]],
            ['question_id' => $attempt['questions'][1]['id'], 'choices' => [2, 1]],
        ]];
        $this->native($token)->postJson("{$this->base}/quiz-attempts/{$attempt['attempt_id']}/submit", $answers)->assertOk()->assertJsonPath('status', 'submitted');
        $this->native($token)->postJson("{$this->base}/quiz-attempts/{$attempt['attempt_id']}/submit", $answers)->assertOk();
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt['attempt_id'], 'score' => 2]);
    }

    public function test_resources_are_scoped_to_the_assignment_audience(): void
    {
        $otherUser = $this->user();
        $this->enroll($this->studentRecord($this->inst, $this->member($otherUser, $this->inst, 'student')), $this->academic($this->inst));
        $teacherToken = $this->nativeLogin($this->teacherUser);
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $file = $this->native($teacherToken)->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('td1.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $resource = $this->native($teacherToken)->postJson("{$this->base}/teaching-resources", ['assignment_id' => $this->assignment->id, 'title' => 'TD 1',
            'description' => 'Exercices', 'kind' => 'homework', 'file_id' => $file, 'due_at' => now()->addDays(3)->toIso8601String()])->assertCreated()->json('resource_id');

        $token = $this->nativeLogin($this->studentUser);
        $this->native($token)->getJson("{$this->base}/me/courses")->assertOk()->assertJsonCount(1, 'courses');
        $this->native($token)->getJson("{$this->base}/courses/{$this->assignment->id}/resources")->assertOk()->assertJsonCount(1, 'resources');
        $access = $this->native($token)->postJson("{$this->base}/files/{$file}/access", ['resource_type' => 'teaching_resource', 'resource_id' => $resource])
            ->assertOk()->json('url');
        $this->resetAuth();
        $this->flushHeaders();
        $this->get($access)->assertOk();

        // T-RES-02 : un étudiant d'un autre groupe ne voit ni la liste ni le fichier.
        $otherToken = $this->nativeLogin($otherUser);
        $this->native($otherToken)->getJson("{$this->base}/courses/{$this->assignment->id}/resources")->assertNotFound();
        $this->native($otherToken)->postJson("{$this->base}/files/{$file}/access", ['resource_type' => 'teaching_resource', 'resource_id' => $resource])->assertNotFound();

        // T-RES-03 : la remise rejouée ne crée pas deux soumissions.
        $mine = $this->native($token)->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('rendu.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $first = $this->native($token)->postJson("{$this->base}/resources/{$resource}/submissions", ['file_id' => $mine, 'client_key' => 'r1'])->assertCreated()->json('submission_id');
        $this->native($token)->postJson("{$this->base}/resources/{$resource}/submissions", ['file_id' => $mine, 'client_key' => 'r1'])->assertOk()->assertJsonPath('submission_id', $first);
        $this->native($teacherToken)->getJson("{$this->base}/resources/{$resource}/submissions")->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_dashboard_projection_and_preferences(): void
    {
        $token = $this->nativeLogin($this->studentUser);
        $this->native($token)->getJson("{$this->base}/me/dashboard")->assertOk()->assertJsonStructure(['next_sessions', 'alerts', 'shortcuts']);
        $rev = $this->native($token)->getJson("{$this->base}/me/dashboard/preferences")->json('revision');
        $this->native($token)->putJson("{$this->base}/me/dashboard/preferences", ['shortcuts' => ['results', 'schedule'], 'revision' => $rev])
            ->assertOk()->assertJsonPath('preferences.shortcuts', ['results', 'schedule']);
        $this->native($token)->putJson("{$this->base}/me/dashboard/preferences", ['shortcuts' => ['courses'], 'revision' => $rev])->assertStatus(409);
        $this->native($token)->putJson("{$this->base}/me/dashboard/preferences", ['shortcuts' => ['inconnu'], 'revision' => $rev])->assertStatus(422);
    }
}
