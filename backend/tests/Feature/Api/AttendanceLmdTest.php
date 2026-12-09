<?php

namespace Tests\Feature\Api;

use App\Domain\Attendance\AttendancePolicy;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradeBatch;
use App\Models\Institution;
use App\Models\Schedule;
use App\Models\TeachingUnit;
use App\Models\CurriculumSubject;
use App\Models\Subject;
use App\Models\CourseAssignment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class AttendanceLmdTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private Institution $inst;

    private object $a;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        $this->travelTo('2026-12-07 10:00:00');
        $this->inst = $this->institution();
        $this->a = $this->academic($this->inst);
        $this->base = "/api/v1/institutions/{$this->inst->id}";
    }

    /** §10.8 : exemple de recette proposé → 6/8 = 75 %, deux séances exclues affichées à part. */
    public function test_attendance_rate_reference_example(): void
    {
        $r = AttendancePolicy::rate(['present' => 5, 'late' => 1, 'excused' => 1, 'absent' => 1, 'unknown' => 1, 'cancelled' => 1],
            ['late_counts_as_present' => true, 'excused_in_denominator' => true]);
        $this->assertSame(75.0, $r['rate']);
        $this->assertSame(['cancelled' => 1, 'not_recorded' => 1], $r['excluded']);
        // Politique locale différente : retard non compté présent, justifiée hors dénominateur → 5/7.
        $this->assertSame(71.43, AttendancePolicy::rate(['present' => 5, 'late' => 1, 'absent' => 1, 'excused' => 1],
            ['late_counts_as_present' => false, 'excused_in_denominator' => false])['rate']);
    }

    public function test_attendance_sheet_corrections_and_justifications(): void
    {
        $teacherUser = $this->user();
        $teacher = $this->teacherProfile($this->member($teacherUser, $this->inst, 'teacher'));
        $assignment = $this->assignment($this->a, $teacher);
        $stranger = $this->user();
        $this->teacherProfile($this->member($stranger, $this->inst, 'teacher'));
        $users = [$this->user(), $this->user()];
        $enrollments = array_map(fn ($u) => $this->enroll($this->studentRecord($this->inst, $this->member($u, $this->inst, 'student')), $this->a), $users);
        $schedule = Schedule::query()->create(['institution_id' => $this->inst->id, 'assignment_id' => $assignment->id, 'remote_url' => 'https://visio.example/c',
            'starts_at' => '2026-12-07 08:00:00', 'ends_at' => '2026-12-07 10:00:00', 'type' => 'CM', 'status' => 'published', 'revision' => 2]);
        $sheet = "{$this->base}/schedules/{$schedule->id}/attendance";

        $token = $this->nativeLogin($teacherUser);
        $this->native($token)->getJson($sheet)->assertOk()->assertJsonCount(2, 'roster')->assertJsonPath('revision', 0);
        $this->native($this->nativeLogin($stranger))->getJson($sheet)->assertNotFound(); // T-ASS-01
        $partial = ['revision' => 0, 'submit' => true, 'records' => [['enrollment_id' => $enrollments[0]->id, 'status' => 'present']]];
        $this->native($token)->putJson($sheet, $partial)->assertStatus(422)->assertJsonPath('error.code', 'SHEET_INCOMPLETE');
        $this->native($token)->putJson($sheet, ['submit' => false] + $partial)->assertOk()->assertJsonPath('missing_count', 1)->assertJsonPath('status', 'draft');
        $this->native($token)->putJson($sheet, ['revision' => 1, 'submit' => true, 'records' => [['enrollment_id' => $enrollments[1]->id, 'status' => 'absent']]],
            ['Idempotency-Key' => 'sheet-key-0001'])->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('missing_count', 0);
        $this->native($token)->putJson($sheet, ['revision' => 1, 'submit' => true, 'records' => [['enrollment_id' => $enrollments[1]->id, 'status' => 'absent']]],
            ['Idempotency-Key' => 'sheet-key-0001'])->assertOk(); // rejeu : même réponse
        $this->assertSame(1, \App\Models\AttendanceSheet::query()->where('schedule_id', $schedule->id)->count());
        $this->native($token)->putJson($sheet, ['revision' => 2, 'submit' => false, 'records' => []])->assertStatus(409)->assertJsonPath('error.code', 'SHEET_LOCKED');

        // F-ASS-02 : correction proposée, validée par une personne distincte ; historique conservé.
        $records = $this->native($token)->getJson($sheet)->json('roster');
        $present = collect($records)->firstWhere('enrollment_id', $enrollments[0]->id)['record'];
        $correction = $this->native($token)->postJson("{$this->base}/attendance-records/{$present['id']}/corrections",
            ['proposed_status' => 'late', 'reason' => 'Arrivé 9h10', 'revision' => $present['revision']])->assertCreated()->json();
        $manager = $this->user();
        $this->member($manager, $this->inst, 'pedagogy_manager');
        $this->webLogin($manager, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/attendance-corrections/{$correction['correction_id']}/decision", ['decision' => 'approve', 'reason' => 'OK', 'revision' => 1])
            ->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('record_revision', 2);
        $this->assertDatabaseHas('attendance_corrections', ['id' => $correction['correction_id'], 'old_status' => 'present', 'new_status' => 'late']);

        // F-ASS-03 : justificatif de sa propre absence uniquement (T-ASS-03).
        $absent = collect($records)->firstWhere('enrollment_id', $enrollments[1]->id)['record'];
        $this->native($this->nativeLogin($users[0]))->postJson("{$this->base}/me/attendance/justifications", ['record_id' => $absent['id'], 'reason_category' => 'family'])
            ->assertNotFound();
        $studentToken = $this->nativeLogin($users[1]);
        $justification = $this->native($studentToken)->postJson("{$this->base}/me/attendance/justifications", ['record_id' => $absent['id'], 'reason_category' => 'family', 'note' => 'Deuil'])
            ->assertCreated()->json('justification_id');
        $this->native($studentToken)->postJson("{$this->base}/me/attendance/justifications", ['record_id' => $absent['id'], 'reason_category' => 'family'])
            ->assertStatus(409);

        // F-ASS-04 : instruction par la scolarité ; justifié ≠ présent.
        $registrar = $this->user();
        $this->member($registrar, $this->inst, 'registrar');
        $this->webLogin($registrar, 'local', 'registrar');
        $this->web()->getJson("{$this->base}/attendance-justifications?status=pending")->assertOk()->assertJsonCount(1, 'items');
        $this->web()->postJson("{$this->base}/attendance-justifications/{$justification}/decision", ['decision' => 'accept', 'reason' => 'Pièce valable', 'revision' => 1])
            ->assertOk()->assertJsonPath('record_status', 'excused');
        $mine = $this->native($studentToken)->getJson("{$this->base}/me/attendance")->assertOk()->json();
        $this->assertSame('excused', $mine['records'][0]['status']);
        $this->assertSame('accepted', $mine['records'][0]['justification']);
        $this->assertSame(0.0, (float) $mine['summary']['rate']);

        // Rapport collectif : agrégats sans motif individuel ; séance annulée exclue (T-ASS-04).
        Schedule::query()->create(['institution_id' => $this->inst->id, 'assignment_id' => $assignment->id, 'remote_url' => 'https://visio.example/c',
            'starts_at' => '2026-12-03 08:00:00', 'ends_at' => '2026-12-03 10:00:00', 'type' => 'CM', 'status' => 'cancelled', 'revision' => 3]);
        $report = $this->web()->getJson("{$this->base}/attendance-reports?period=2026-12-01/2026-12-31&class_id={$this->a->class->id}")->assertOk()->json();
        $this->assertSame(['late' => 1, 'excused' => 1], array_intersect_key($report['counts'], ['late' => 0, 'excused' => 0]));
        $this->assertSame(1, $report['counts']['cancelled_sessions']);
        $this->assertSame(50.0, (float) $report['aggregate']['rate']);
        $this->assertStringNotContainsString('Deuil', json_encode($report));
    }

    public function test_grading_rule_approval_simulation_and_jury_cycle(): void
    {
        $author = $this->user();
        $this->member($author, $this->inst, 'pedagogy_manager');
        $approver = $this->user();
        $approverMembership = $this->member($approver, $this->inst, 'pedagogy_manager');
        $authorMembership = \App\Models\Membership::query()->where('user_id', $author->id)->first();
        $rule = ['scale' => 20, 'absence' => 'block', 'unit_pass_threshold' => 10, 'compensation' => ['enabled' => false],
            'rounding' => ['decimals' => 2, 'mode' => 'half_up'], 'jury' => ['quorum' => 1]];

        $this->webLogin($author, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/grading-rules", ['curriculum_id' => $this->a->curriculum->id, 'effective_year_id' => $this->a->year->id,
            'rule_data' => ['scale' => 0, 'absence' => 'x'], 'source_reference' => 'Arrêté 2026-01'])->assertStatus(422)->assertJsonPath('error.code', 'RULE_INVALID');
        $created = $this->web()->postJson("{$this->base}/grading-rules", ['curriculum_id' => $this->a->curriculum->id, 'effective_year_id' => $this->a->year->id,
            'rule_data' => $rule, 'source_reference' => 'Arrêté 2026-01'])->assertCreated()->json();

        // §10.9 : UE A (6 cr., matières coef 2 et 1 : 12 et 9) = 11 ; UE B (4 cr.) = 8 → 6 crédits sans compensation, 9,8.
        $case = ['units' => [
            ['credits' => 6, 'subjects' => [
                ['coefficient' => 2, 'evaluations' => [['score' => 12, 'max_score' => 20, 'weight' => 1, 'absence_status' => 'none']]],
                ['coefficient' => 1, 'evaluations' => [['score' => 9, 'max_score' => 20, 'weight' => 1, 'absence_status' => 'none']]],
            ]],
            ['credits' => 4, 'subjects' => [['coefficient' => 1, 'evaluations' => [['score' => 8, 'max_score' => 20, 'weight' => 1, 'absence_status' => 'none']]]]],
        ]];
        $sim = $this->web()->postJson("{$this->base}/grading-rules/{$created['rule_id']}/simulate", ['example_cases' => [$case]])->assertOk()->json('results.0.result');
        $this->assertSame(9.8, $sim['average']);
        $this->assertEquals(6, $sim['credits_acquired']);
        $this->assertEquals(11, $sim['units'][0]['value']);

        $approve = ['revision' => $created['revision'], 'source_reference' => 'Arrêté 2026-01', 'decision' => 'approve', 'reason' => 'Conforme'];
        $this->web()->postJson("{$this->base}/grading-rules/{$created['rule_id']}/approve", $approve)->assertStatus(403)->assertJsonPath('error.code', 'DISTINCT_APPROVER_REQUIRED');
        $this->webLogin($approver, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/grading-rules/{$created['rule_id']}/approve", ['source_reference' => 'Autre'] + $approve)->assertStatus(409);
        $this->web()->postJson("{$this->base}/grading-rules/{$created['rule_id']}/approve", $approve)->assertOk()->assertJsonPath('status', 'approved');

        // Notes validées : 14/20 pour l'étudiant ; aucune note pour le pair → dossier incomplet.
        $teacher = $this->teacherProfile($this->member($this->user(), $this->inst, 'teacher'));
        $assignment = $this->assignment($this->a, $teacher);
        $studentUser = $this->user();
        $enrollment = $this->enroll($this->studentRecord($this->inst, $this->member($studentUser, $this->inst, 'student')), $this->a);
        $peer = $this->enroll($this->studentRecord($this->inst), $this->a);
        $assessment = Assessment::query()->create(['institution_id' => $this->inst->id, 'assignment_id' => $assignment->id, 'title' => 'Examen',
            'max_score' => 20, 'weight' => 1, 'session' => 'normale', 'mode' => 'written', 'status' => 'published']);
        $batch = GradeBatch::query()->create(['institution_id' => $this->inst->id, 'assessment_id' => $assessment->id, 'status' => 'validated', 'revision' => 4]);
        $grade = Grade::query()->create(['institution_id' => $this->inst->id, 'batch_id' => $batch->id, 'enrollment_id' => $enrollment->id,
            'score' => 14, 'absence_status' => 'none', 'revision' => 1, 'entered_by' => $authorMembership->id]);

        // F-LMD-02
        $this->webLogin($author, 'local', 'pedagogy_manager');
        $jury = $this->web()->postJson("{$this->base}/jury-sessions", ['semester_id' => $this->a->semester->id, 'class_id' => $this->a->class->id,
            'rule_id' => $created['rule_id'], 'session_code' => 'S1-N', 'member_ids' => [$authorMembership->id, $approverMembership->id]])->assertCreated()->json();
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/calculate", ['revision' => 1])->assertStatus(202);
        $show = $this->web()->getJson("{$this->base}/jury-sessions/{$jury['jury_id']}")->assertOk()->assertJsonPath('status', 'calculated')->json();
        $decisions = collect($show['decisions'])->keyBy('enrollment_id');
        $this->assertSame('pass', $decisions[$enrollment->id]['decision_code']);
        $this->assertSame('incomplete', $decisions[$peer->id]['decision_code']);
        // T-LMD-02 : même données et même règle → mêmes propositions et même empreinte.
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/calculate", ['revision' => $show['revision']])->assertStatus(202);
        $again = $this->web()->getJson("{$this->base}/jury-sessions/{$jury['jury_id']}")->json();
        $this->assertSame($show['decision_set_hash'], $again['decision_set_hash']);

        // T-LMD-03 : rien pour l'étudiant avant publication.
        $token = $this->nativeLogin($studentUser);
        $this->native($token)->getJson("{$this->base}/me/jury-decisions")->assertOk()->assertJsonCount(0, 'decisions');

        // F-LMD-03 : dérogation motivée, dossier incomplet non délibérable, approbation figée.
        $this->web()->putJson("{$this->base}/jury-sessions/{$jury['jury_id']}/decisions", ['revision' => $again['revision'],
            'decisions' => [['enrollment_id' => $peer->id, 'decision_code' => 'pass', 'reason' => 'x']]])->assertStatus(422);
        $this->web()->putJson("{$this->base}/jury-sessions/{$jury['jury_id']}/decisions", ['revision' => $again['revision'],
            'decisions' => [['enrollment_id' => $enrollment->id, 'decision_code' => 'ADM-J']]])->assertStatus(422);
        $hash = $this->web()->putJson("{$this->base}/jury-sessions/{$jury['jury_id']}/decisions", ['revision' => $again['revision'],
            'decisions' => [['enrollment_id' => $enrollment->id, 'decision_code' => 'pass', 'reason' => null]]])->assertOk()->json();
        // Le président (premier membre) ne peut publier sur sa seule approbation.
        $ref = $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/approvals", ['approved_hash' => $hash['decision_set_hash'], 'decision' => 'approve'])
            ->assertCreated()->json('approval_ref');
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/approvals", ['approved_hash' => $hash['decision_set_hash'], 'decision' => 'approve'])
            ->assertStatus(409)->assertJsonPath('error.code', 'ALREADY_APPROVED');
        $publish = ['revision' => $hash['revision'], 'approval_ref' => $ref, 'decision_set_hash' => $hash['decision_set_hash']];
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/publish", $publish)->assertStatus(422)->assertJsonPath('error.code', 'DISTINCT_APPROVAL_REQUIRED');
        $this->webLogin($approver, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/approvals", ['approved_hash' => $hash['decision_set_hash'], 'decision' => 'approve'])->assertCreated();
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/publish", $publish)->assertStatus(403)->assertJsonPath('error.code', 'JURY_PRESIDENT_REQUIRED');

        // Source modifiée après calcul : publication refusée (RG-28).
        $grade->update(['score' => 15, 'revision' => 2]);
        $this->webLogin($author, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/publish", $publish)->assertStatus(409)->assertJsonPath('error.code', 'SOURCES_CHANGED');
        $grade->update(['score' => 14, 'revision' => 1]);
        $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/publish", $publish)->assertOk()->assertJsonPath('status', 'published');

        $mine = $this->native($token)->getJson("{$this->base}/me/jury-decisions")->assertOk()->assertJsonCount(1, 'decisions')->json();
        $this->assertSame('pass', $mine['decisions'][0]['decision_code']);
        $this->assertEquals(6, $mine['credits_summary']['acquired']);
        $this->assertDatabaseHas('jury_decisions', ['jury_id' => $jury['jury_id'], 'enrollment_id' => $peer->id, 'status' => 'withheld']);

        // F-LMD-05 : rectification liée ; la décision initiale reste consultable ; UE comptée une fois.
        $retake = Assessment::query()->create(['institution_id' => $this->inst->id, 'assignment_id' => $assignment->id, 'title' => 'Rattrapage',
            'max_score' => 20, 'weight' => 1, 'session' => 'rattrapage', 'mode' => 'written', 'status' => 'published']);
        $rect = $this->web()->postJson("{$this->base}/jury-sessions/{$jury['jury_id']}/rectifications", ['reason' => 'Rattrapage', 'eligible_enrollment_ids' => [$enrollment->id],
            'assessment_ids' => [$retake->id], 'revision' => $hash['revision'] + 1])->assertCreated()->json();
        $this->native($token)->getJson("{$this->base}/me/jury-decisions")->assertJsonPath('decisions.0.retake_pending', true);
        $retakeBatch = GradeBatch::query()->create(['institution_id' => $this->inst->id, 'assessment_id' => $retake->id, 'status' => 'validated', 'revision' => 4]);
        Grade::query()->create(['institution_id' => $this->inst->id, 'batch_id' => $retakeBatch->id, 'enrollment_id' => $enrollment->id,
            'score' => 16, 'absence_status' => 'none', 'revision' => 1, 'entered_by' => $authorMembership->id]);
        $this->web()->postJson("{$this->base}/jury-sessions/{$rect['rectification_jury_id']}/calculate", ['revision' => 1])->assertStatus(202);
        $r = $this->web()->getJson("{$this->base}/jury-sessions/{$rect['rectification_jury_id']}")->json();
        $this->assertCount(1, $r['decisions']);
        $this->assertSame('blocked', $r['decisions'][0]['units'][0]['status']); // retake.mode absent : pas de remplacement implicite
    }
}
