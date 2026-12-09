<?php

namespace Tests\Feature\Api;

use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Student;
use App\Support\Api\Revision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class CampusPathTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private Institution $inst;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        $this->travelTo('2026-12-07 10:00:00');
        $this->inst = $this->institution();
        $this->base = "/api/v1/institutions/{$this->inst->id}";
    }

    private function programRevision(Program $program): int
    {
        return Revision::stamp($program->refresh());
    }

    public function test_campuses_assignments_and_travel_conflicts(): void
    {
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $camp = ['name' => 'Site', 'city' => 'Abidjan', 'address' => 'Cocody', 'timezone' => 'Africa/Abidjan'];

        $a = $this->web()->postJson("{$this->base}/campuses", ['code' => 'NORD'] + $camp)->assertCreated()->json('campus_id');
        $b = $this->web()->postJson("{$this->base}/campuses", ['code' => 'SUD'] + $camp)->assertCreated()->json('campus_id');
        $this->web()->postJson("{$this->base}/campuses", ['code' => 'NORD'] + $camp)->assertStatus(422)->assertJsonPath('error.code', 'DUPLICATE_CODE');
        // T-CAM-01 : une autre institution peut employer le même code.
        $other = $this->institution();
        $otherAdmin = $this->user();
        $this->member($otherAdmin, $other, 'institution_admin');
        $this->webLogin($otherAdmin, 'local', 'institution_admin');
        $this->web()->postJson("/api/v1/institutions/{$other->id}/campuses", ['code' => 'NORD'] + $camp)->assertCreated();
        $this->web()->patchJson("{$this->base}/campuses/{$a}", ['revision' => 1, 'name' => 'X'])->assertStatus(403); // contexte d'une autre institution

        $this->webLogin($admin, 'local', 'institution_admin');
        $x = $this->academic($this->inst);
        $y = $this->academic($this->inst);
        $room = Classroom::query()->create(['institution_id' => $this->inst->id, 'code' => 'S1', 'capacity' => 30, 'status' => 'active']);
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $x->program->id, 'campus_ids' => [$a, $b], 'class_id' => $x->class->id,
            'travel_buffer_minutes' => 45, 'revision' => $this->programRevision($x->program)])->assertOk()->assertJsonCount(3, 'assignment_refs');
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $y->program->id, 'campus_ids' => [$b], 'class_id' => $y->class->id,
            'classroom_id' => $room->id, 'revision' => 1])->assertStatus(409);
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $y->program->id, 'campus_ids' => [$b], 'class_id' => $x->class->id,
            'revision' => $this->programRevision($y->program)])->assertStatus(422); // groupe d'un autre programme
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $y->program->id, 'campus_ids' => [$b], 'class_id' => $y->class->id,
            'classroom_id' => $room->id, 'revision' => $this->programRevision($y->program)])->assertOk();

        // T-CAM-02 : un enseignant ne peut être planifié sur deux campus incompatibles dans le temps.
        $teacher = $this->teacherProfile($this->member($this->user(), $this->inst, 'teacher'));
        $ax = $this->assignment($x, $teacher);
        $ay = $this->assignment($y, $teacher);
        $planner = $this->user();
        $this->member($planner, $this->inst, 'pedagogy_manager');
        $this->webLogin($planner, 'local', 'pedagogy_manager');
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $ax->id, 'remote_url' => 'https://visio.example/x',
            'starts_at' => '2026-12-14T08:00:00Z', 'ends_at' => '2026-12-14T10:00:00Z', 'type' => 'CM'])->assertCreated();
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $ay->id, 'classroom_id' => $room->id,
            'starts_at' => '2026-12-14T10:15:00Z', 'ends_at' => '2026-12-14T12:00:00Z', 'type' => 'TD'])
            ->assertStatus(409)->assertJsonPath('error.code', 'TRAVEL_CONFLICT');
        $this->web()->postJson("{$this->base}/schedules", ['assignment_id' => $ay->id, 'classroom_id' => $room->id,
            'starts_at' => '2026-12-14T11:00:00Z', 'ends_at' => '2026-12-14T12:00:00Z', 'type' => 'TD'])->assertCreated();

        // Site avec séances futures : archivage refusé ; changement de site du groupe refusé.
        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->patchJson("{$this->base}/campuses/{$a}", ['revision' => 1, 'status' => 'archived'])->assertStatus(409)->assertJsonPath('error.code', 'CAMPUS_IN_USE');
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $x->program->id, 'campus_ids' => [$b], 'class_id' => $x->class->id,
            'revision' => $this->programRevision($x->program)])->assertStatus(409)->assertJsonPath('error.code', 'CAMPUS_ASSIGNMENT_IN_USE');
        $this->web()->getJson("{$this->base}/campuses")->assertOk()->assertJsonCount(2, 'items');
    }

    public function test_admission_contract_transitions_and_history(): void
    {
        $registrar = $this->user();
        $this->member($registrar, $this->inst, 'registrar');
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $x = $this->academic($this->inst);
        $this->webLogin($admin, 'local', 'institution_admin');
        $campus = $this->web()->postJson("{$this->base}/campuses", ['code' => 'C1', 'name' => 'Site', 'city' => 'Abidjan', 'address' => 'Plateau', 'timezone' => 'Africa/Abidjan'])->json('campus_id');
        $unoffered = $this->web()->postJson("{$this->base}/campuses", ['code' => 'C2', 'name' => 'Site 2', 'city' => 'Abidjan', 'address' => 'Yopougon', 'timezone' => 'Africa/Abidjan'])->json('campus_id');
        $this->web()->putJson("{$this->base}/campus-assignments", ['program_id' => $x->program->id, 'campus_ids' => [$campus], 'revision' => $this->programRevision($x->program)])->assertOk();

        // F-PAR-01 / T-PAR-01
        $this->webLogin($registrar, 'local', 'registrar');
        $payload = ['identity' => ['matricule' => 'ADM-001', 'first_name' => 'Awa', 'last_name' => 'Koné'], 'source_ref' => 'PV-2026-17',
            'program_id' => $x->program->id, 'year_id' => $x->year->id, 'decision_date' => '2026-07-15'];
        $admission = $this->web()->postJson("{$this->base}/admissions", $payload)->assertCreated()->json();
        $this->web()->postJson("{$this->base}/admissions", $payload)->assertOk()->assertJsonPath('admission_id', $admission['admission_id']);
        $this->web()->postJson("{$this->base}/admissions", ['source_ref' => 'PV-2026-17', 'student_id' => $this->studentRecord($this->inst)->id] + $payload)
            ->assertStatus(409)->assertJsonPath('error.code', 'ADMISSION_CONFLICT');
        $this->assertSame(1, \App\Models\Admission::query()->where('source_ref', 'PV-2026-17')->count());
        $enroll = ['student_id' => $admission['student_id'], 'class_id' => $x->class->id, 'start_date' => '2026-12-07'];
        $this->web()->postJson("{$this->base}/enrollments", $enroll)->assertStatus(422)->assertJsonPath('error.code', 'STUDENT_INACTIVE'); // non admis
        $this->web()->postJson("{$this->base}/admissions/{$admission['admission_id']}/decisions", ['decision' => 'approve', 'reason' => 'PV conforme', 'revision' => 1])
            ->assertOk()->assertJsonPath('status', 'approved');
        $enrollmentId = $this->web()->postJson("{$this->base}/enrollments", $enroll)->assertCreated()->json('enrollment_id');
        $this->web()->postJson("{$this->base}/admissions/{$admission['admission_id']}/decisions", ['decision' => 'cancel', 'reason' => 'Erreur', 'revision' => 2])
            ->assertStatus(409)->assertJsonPath('error.code', 'ENROLLMENT_ACTIVE');

        // F-PAR-02 : contrat versionné, site offert par la formation.
        $contract = "{$this->base}/enrollments/{$enrollmentId}/study-contract";
        $this->web()->getJson($contract)->assertOk()->assertJsonPath('state', 'awaiting_contract');
        $this->web()->putJson($contract, ['revision' => 0, 'administrative_status' => 'validated', 'unit_ids' => [$x->unit->id], 'campus_id' => $unoffered])
            ->assertStatus(422)->assertJsonPath('error.code', 'CAMPUS_NOT_OFFERED');
        $foreignUnit = $this->academic($this->inst)->unit->id;
        $this->web()->putJson($contract, ['revision' => 0, 'administrative_status' => 'validated', 'unit_ids' => [$foreignUnit], 'campus_id' => $campus])
            ->assertStatus(422)->assertJsonPath('error.code', 'CONTRACT_INVALID');
        $this->web()->putJson($contract, ['revision' => 0, 'administrative_status' => 'pending', 'unit_ids' => [$x->unit->id], 'campus_id' => $campus])
            ->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('revision', 1);
        $this->web()->putJson($contract, ['revision' => 0, 'administrative_status' => 'validated', 'unit_ids' => [$x->unit->id], 'campus_id' => $campus])->assertStatus(409);
        $this->web()->putJson($contract, ['revision' => 1, 'administrative_status' => 'validated', 'unit_ids' => [$x->unit->id], 'campus_id' => $campus])
            ->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('revision', 2);
        $this->assertDatabaseHas('study_contracts', ['enrollment_id' => $enrollmentId, 'revision' => 1, 'status' => 'replaced']);

        // F-PAR-03 : interruption, reprise, transfert interne ; rétroactivité interdite.
        $student = Student::query()->find($admission['student_id']);
        $transitions = "{$this->base}/students/{$student->id}/transitions";
        $this->web()->postJson($transitions, ['kind' => 'interruption', 'source_enrollment_id' => $enrollmentId, 'effective_date' => '2026-12-01', 'reason' => 'Santé'])
            ->assertStatus(422)->assertJsonPath('error.code', 'RETROACTIVE_FORBIDDEN');
        $this->web()->postJson($transitions, ['kind' => 'interruption', 'source_enrollment_id' => $enrollmentId, 'effective_date' => '2026-12-08', 'reason' => 'Santé'])->assertCreated();
        $this->assertSame('interrupted', Enrollment::query()->find($enrollmentId)->status);
        $this->web()->postJson($transitions, ['kind' => 'resumption', 'source_enrollment_id' => $enrollmentId, 'effective_date' => '2027-01-05', 'reason' => 'Reprise'])->assertCreated();
        $sameYear = \App\Models\ClassGroup::query()->create(['institution_id' => $this->inst->id, 'year_id' => $x->year->id, 'curriculum_id' => $x->curriculum->id,
            'code' => 'G-BIS', 'capacity' => 10, 'status' => 'active']);
        $target = $this->web()->postJson($transitions, ['kind' => 'internal_transfer', 'source_enrollment_id' => $enrollmentId, 'target_class_id' => $sameYear->id,
            'effective_date' => '2027-01-10', 'reason' => 'Changement de groupe'])->assertCreated()->json('target_enrollment_id');
        $this->assertSame('transferred', Enrollment::query()->find($enrollmentId)->status);
        $this->assertSame('active', Enrollment::query()->find($target)->status);
        $this->web()->getJson($transitions)->assertOk()->assertJsonCount(3, 'items');

        // F-PAR-04 : l'étudiant rattaché voit son parcours, ancienne inscription conservée.
        $studentUser = $this->user();
        $student->membership_id = $this->member($studentUser, $this->inst, 'student')->id;
        $student->save();
        $token = $this->nativeLogin($studentUser);
        $this->native($token)->getJson("{$this->base}/me/academic-history")->assertOk()
            ->assertJsonCount(2, 'enrollments')->assertJsonCount(1, 'contracts')->assertJsonCount(0, 'published_decisions');
        $this->native($token)->getJson($contract)->assertOk()->assertJsonPath('contract.status', 'approved');
        // T-PAR-05 : pas de clôture sans décision publiée.
        $this->web()->postJson("{$this->base}/students/{$student->id}/completion", ['decision_id' => 999999, 'completion_date' => '2027-07-01',
            'outcome' => 'graduated', 'alumni_access' => true, 'reason' => 'Fin'])->assertStatus(422)->assertJsonPath('error.code', 'DECISION_NOT_PUBLISHED');
    }
}
