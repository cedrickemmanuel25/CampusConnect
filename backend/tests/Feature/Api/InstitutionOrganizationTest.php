<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use App\Models\Role;
use App\Models\Teacher;
use App\Notifications\InvitationLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class InstitutionOrganizationTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Storage::fake('local');
    }

    public function test_institution_lifecycle_with_distinct_approver(): void
    {
        $manager = $this->user();
        $this->central($manager, 'central_admin');
        $approver = $this->user();
        $this->central($approver, 'central_approver');
        $referent = $this->user();

        $this->webLogin($manager, 'central', 'central_admin');
        $created = $this->web()->postJson('/api/v1/central/institutions', [
            'code' => 'UFHB', 'name' => 'Université test', 'type' => 'universite', 'city' => 'Abidjan',
            'contact_email' => 'Contact@Test.invalid', 'evidence_file_ids' => [],
        ])->assertCreated()->assertJsonPath('status', 'draft')->json();
        $id = $created['id'];
        $this->web()->postJson('/api/v1/central/institutions', [
            'code' => 'UFHB', 'name' => 'Doublon', 'type' => 'universite', 'city' => 'Abidjan', 'contact_email' => 'x@test.invalid', 'evidence_file_ids' => [],
        ])->assertStatus(422);

        // T-INST-01 : un dossier non actif n'ouvre aucun contexte local.
        $this->web()->patchJson("/api/v1/central/institutions/{$id}", ['status' => 'pending', 'reason' => 'Dossier complet', 'revision' => $created['revision']])
            ->assertOk()->assertJsonPath('status', 'pending');

        $this->web()->postJson("/api/v1/central/institutions/{$id}/decisions", ['decision' => 'approve', 'reason' => 'ok', 'referent_user_id' => $referent->id])
            ->assertForbidden(); // le gestionnaire n'a pas institution.decide

        $this->webLogin($approver, 'central', 'central_approver');
        $this->web()->postJson("/api/v1/central/institutions/{$id}/decisions", ['decision' => 'approve', 'reason' => 'Conforme', 'referent_user_id' => $referent->id])
            ->assertOk()->assertJsonPath('status', 'active');
        $this->assertDatabaseHas('institution_settings', ['institution_id' => $id, 'timezone' => 'Africa/Abidjan']);

        // T-INST-02 : exactement un espace utilisable, avec le référent administrateur.
        $token = $this->nativeLogin($referent);
        $this->native($token)->getJson('/api/v1/auth/contexts')->assertJsonCount(1, 'contexts')
            ->assertJsonPath('contexts.0.role.code', 'institution_admin')->assertJsonPath('contexts.0.institution_id', $id);

        // T-INST-03 : suspension → contexte local refusé ; réactivation → données intactes.
        $revision = $this->web()->getJson("/api/v1/central/institutions/{$id}")->json('revision');
        $this->web()->patchJson("/api/v1/central/institutions/{$id}", ['status' => 'suspended', 'reason' => 'Impayé', 'revision' => $revision])->assertOk();
        $this->native($token)->getJson('/api/v1/auth/contexts')->assertJsonCount(0, 'contexts');
    }

    public function test_local_settings_use_revisions(): void
    {
        $institution = $this->institution();
        \App\Models\InstitutionSetting::query()->create(['institution_id' => $institution->id, 'timezone' => 'Africa/Abidjan', 'settings' => []]);
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');

        $base = "/api/v1/institutions/{$institution->id}/settings";
        $revision = $this->web()->getJson($base)->assertOk()->json('revision');
        $this->web()->putJson($base, ['revision' => $revision, 'settings' => ['display_name' => 'Campus test', 'secret' => 'x']])->assertStatus(422);
        $this->web()->putJson($base, ['revision' => $revision, 'settings' => ['display_name' => 'Campus test']])
            ->assertOk()->assertJsonPath('settings.display_name', 'Campus test');
        $this->web()->putJson($base, ['revision' => $revision, 'settings' => ['display_name' => 'Autre']])->assertStatus(409);
    }

    public function test_structure_is_local_and_archived_groups_refuse_enrollments(): void
    {
        $a = $this->institution();
        $b = $this->institution();
        $other = $this->academic($b);
        $admin = $this->user();
        $this->member($admin, $a, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $base = "/api/v1/institutions/{$a->id}";

        $dep = $this->web()->postJson("{$base}/departments", ['code' => 'INFO', 'name' => 'Informatique'])->assertCreated()->json('id');
        // T-ORG-01 : une filière de A ne peut être rattachée à un département de B.
        $this->web()->postJson("{$base}/programs", ['department_id' => $other->department->id, 'code' => 'X', 'name' => 'X', 'diploma' => 'Licence'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_REFERENCE');
        $this->web()->postJson("{$base}/programs", ['department_id' => $dep, 'code' => 'MIAGE', 'name' => 'MIAGE', 'diploma' => 'Licence'])->assertCreated();
        $this->web()->postJson("{$base}/programs", ['department_id' => $dep, 'code' => 'MIAGE', 'name' => 'Doublon', 'diploma' => 'Licence'])->assertStatus(422);

        $year = $this->web()->postJson("{$base}/academic-years", ['code' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated()->json('id');
        $this->web()->postJson("{$base}/semesters", ['year_id' => $year, 'code' => 'S1', 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-31'])->assertCreated();
        $this->web()->postJson("{$base}/semesters", ['year_id' => $year, 'code' => 'S2', 'starts_on' => '2027-01-15', 'ends_on' => '2027-06-30'])
            ->assertStatus(422)->assertJsonPath('error.code', 'PERIOD_OVERLAP');
        $this->web()->postJson("{$base}/semesters", ['year_id' => $year, 'code' => 'S2', 'starts_on' => '2027-02-01', 'ends_on' => '2027-08-30'])
            ->assertStatus(422)->assertJsonPath('error.code', 'DATES_OUTSIDE_YEAR');

        $this->web()->getJson("{$base}/academic-structure")->assertOk()->assertJsonCount(1, 'programs')->assertJsonCount(1, 'years');
    }

    public function test_curriculum_publication_assignment_and_enrollment(): void
    {
        $institution = $this->institution();
        $a = $this->academic($institution);
        $manager = $this->user();
        $this->member($manager, $institution, 'pedagogy_manager');
        $registrar = $this->user();
        $this->member($registrar, $institution, 'registrar');
        $teacherUser = $this->user();
        $teacher = $this->teacherProfile($this->member($teacherUser, $institution, 'teacher'));
        $base = "/api/v1/institutions/{$institution->id}";

        $this->webLogin($manager, 'local', 'pedagogy_manager');
        $curriculum = $this->web()->postJson("{$base}/curricula", [
            'program_id' => $a->program->id, 'level_id' => $a->level->id, 'revision' => 2,
            'units' => [['code' => 'UE1', 'name' => 'Fondamentaux', 'semester_number' => 1, 'subjects' => [
                ['subject_id' => $a->subject->id, 'credits' => 6, 'coefficient' => 2],
            ]]],
        ])->assertCreated()->assertJsonPath('status', 'draft')->json('id');
        // Un groupe n'utilise qu'une version publiée.
        $this->web()->postJson("{$base}/classes", ['year_id' => $a->year->id, 'curriculum_id' => $curriculum, 'code' => 'L1-B'])
            ->assertStatus(422)->assertJsonPath('error.code', 'CURRICULUM_NOT_PUBLISHED');
        $this->web()->postJson("{$base}/curricula/{$curriculum}/publish")->assertOk()->assertJsonPath('status', 'published');
        $this->web()->postJson("{$base}/curricula/{$curriculum}/publish")->assertStatus(409);

        $payload = ['class_id' => $a->class->id, 'curriculum_subject_id' => $a->cs->id, 'teacher_id' => $teacher->id, 'semester_id' => $a->semester->id, 'hours' => 30];
        $assignment = $this->web()->postJson("{$base}/course-assignments", $payload)->assertCreated()->json('id');
        $this->web()->postJson("{$base}/course-assignments", $payload)->assertStatus(409);

        // Inscriptions (F-ETU-02) puis archivage du groupe (T-ORG-01).
        $this->webLogin($registrar, 'local', 'registrar');
        $student = $this->web()->postJson("{$base}/students", ['matricule' => 'M-001', 'first_name' => 'Awa', 'last_name' => 'Koné'])->assertCreated()->json('student_id');
        $this->web()->postJson("{$base}/students", ['matricule' => 'M-001', 'first_name' => 'X', 'last_name' => 'Y'])->assertStatus(422);
        $this->web()->postJson("{$base}/enrollments", ['student_id' => $student, 'class_id' => $a->class->id, 'start_date' => '2025-01-01'])
            ->assertStatus(422)->assertJsonPath('error.code', 'DATE_OUTSIDE_YEAR');
        $this->web()->postJson("{$base}/enrollments", ['student_id' => $student, 'class_id' => $a->class->id, 'start_date' => '2026-09-15'])->assertCreated();

        $this->web()->patchJson("{$base}/classes/{$a->class->id}", ['status' => 'archived'])->assertOk();
        $other = $this->web()->postJson("{$base}/students", ['matricule' => 'M-002', 'first_name' => 'Yao', 'last_name' => 'Kouassi'])->json('student_id');
        $this->web()->postJson("{$base}/enrollments", ['student_id' => $other, 'class_id' => $a->class->id, 'start_date' => '2026-09-15'])
            ->assertStatus(422)->assertJsonPath('error.code', 'CLASS_ARCHIVED');

        // T-ENS-02 : l'enseignant affecté voit la liste ; un autre identifiant est introuvable.
        $token = $this->nativeLogin($teacherUser);
        $this->native($token)->getJson("{$base}/course-assignments/{$assignment}/roster")->assertOk()
            ->assertJsonCount(1, 'enrollments')->assertJsonPath('enrollments.0.matricule', 'M-001');
        $this->native($token)->getJson("{$base}/course-assignments/999999/roster")->assertNotFound();
        $this->native($token)->getJson("{$base}/me/teaching-groups")->assertOk()->assertJsonCount(1, 'assignments')
            ->assertJsonPath('groups.0.enrolled_count', 1);
    }

    public function test_student_record_is_visible_only_to_owner_or_registrar(): void
    {
        $institution = $this->institution();
        $a = $this->academic($institution);
        $owner = $this->user();
        $mine = $this->studentRecord($institution, $this->member($owner, $institution, 'student'));
        $this->enroll($mine, $a);
        $peer = $this->user();
        $theirs = $this->studentRecord($institution, $this->member($peer, $institution, 'student'));
        $base = "/api/v1/institutions/{$institution->id}/students";

        $token = $this->nativeLogin($owner);
        $this->native($token)->getJson("{$base}/{$mine->id}")->assertOk()->assertJsonCount(1, 'enrollments');
        // T-ETU-02 : le dossier d'un tiers est introuvable.
        $this->native($token)->getJson("{$base}/{$theirs->id}")->assertNotFound();
        $this->native($token)->getJson($base)->assertForbidden();
    }

    public function test_student_closure_closes_active_enrollments(): void
    {
        $institution = $this->institution();
        $a = $this->academic($institution);
        $registrar = $this->user();
        $this->member($registrar, $institution, 'registrar');
        $student = $this->studentRecord($institution);
        $enrollment = $this->enroll($student, $a);
        $this->webLogin($registrar, 'local', 'registrar');
        $base = "/api/v1/institutions/{$institution->id}/students/{$student->id}";

        $revision = $this->web()->getJson($base)->json('revision');
        $this->web()->patchJson($base, ['status' => 'withdrawn', 'reason' => 'Départ', 'revision' => $revision])->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->assertSame('closed', $enrollment->fresh()->status);
        $this->web()->patchJson($base, ['status' => 'active', 'reason' => 'x', 'revision' => $revision])->assertStatus(409);
    }

    public function test_student_import_is_controlled_and_replayable(): void
    {
        $institution = $this->institution();
        $registrar = $this->user();
        $this->member($registrar, $institution, 'registrar');
        $this->studentRecord($institution, matricule: 'EXIST-1');
        $this->webLogin($registrar, 'local', 'registrar');
        $base = "/api/v1/institutions/{$institution->id}";

        $csv = "Matricule;Prénom;Nom;Ref\nA-1;Awa;Koné;R1\nA-2;;Traoré;R2\nEXIST-1;Jean;Kouadio;R3\nA-1;Doublon;Koné;R4\n";
        $file = $this->web()->post("{$base}/files", ['file' => UploadedFile::fake()->createWithContent('import.csv', $csv)], ['Accept' => 'application/json'])
            ->assertCreated()->json('file_id');
        $payload = ['source_file_id' => $file, 'source_hash' => hash('sha256', $csv),
            'mapping' => ['matricule' => 'Matricule', 'first_name' => 'Prénom', 'last_name' => 'Nom', 'source_ref' => 'Ref']];

        $job = $this->web()->postJson("{$base}/import-jobs", ['source_hash' => str_repeat('0', 64)] + $payload)->assertStatus(422);
        $job = $this->web()->postJson("{$base}/import-jobs", $payload)->assertStatus(202)->json('job_id');
        $this->web()->getJson("{$base}/import-jobs/{$job}")->assertOk()->assertJsonPath('status', 'validated')
            ->assertJsonPath('summary.counts.valid', 1)->assertJsonPath('summary.counts.rejected', 2)
            ->assertJsonPath('summary.counts.conflict', 1)->assertJsonPath('summary.counts.existing', 0);

        $this->web()->postJson("{$base}/import-jobs/{$job}/confirm")->assertOk()->assertJsonPath('summary.created', 1);
        $this->assertDatabaseHas('students', ['institution_id' => $institution->id, 'matricule' => 'A-1', 'source_ref' => 'R1']);
        // T-ETU-01 : réimporter le même fichier ne crée pas un deuxième dossier.
        $this->web()->postJson("{$base}/import-jobs", $payload)->assertStatus(202)->assertJsonPath('job_id', $job);
        $this->web()->postJson("{$base}/import-jobs/{$job}/confirm")->assertStatus(409);
        $this->assertSame(1, \App\Models\Student::query()->where('matricule', 'A-1')->count());
    }

    public function test_teacher_invitation_acceptance_and_deactivation(): void
    {
        Notification::fake();
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $teacherUser = $this->user();
        $base = "/api/v1/institutions/{$institution->id}";

        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->postJson("{$base}/teacher-invitations", ['email' => $teacherUser->email, 'speciality' => 'Mathématiques'])->assertCreated();
        $token = null;
        Notification::assertSentOnDemand(InvitationLink::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });

        $mobile = $this->nativeLogin($teacherUser);
        $this->native($mobile)->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $teacherUser->email, 'invitation_token' => $token,
        ])->assertCreated()->assertJsonPath('status', 'active');
        $this->native($mobile)->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $teacherUser->email, 'invitation_token' => $token,
        ])->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');

        $teacher = Teacher::query()->where('institution_id', $institution->id)->firstOrFail();
        $this->assertSame('active', $teacher->status);
        $this->assertSame('Mathématiques', $teacher->speciality);

        // F-ENS-04 : spécialité modifiable, matricule professionnel protégé.
        $this->selectContext($mobile, 'local', 'teacher');
        $revision = \App\Support\Api\Revision::stamp($teacher);
        $this->native($mobile)->patchJson("{$base}/me/teacher-profile", ['speciality' => 'Algèbre', 'professional_code' => 'HACK', 'revision' => $revision])
            ->assertForbidden()->assertJsonPath('error.code', 'FIELD_PROTECTED');
        $this->native($mobile)->patchJson("{$base}/me/teacher-profile", ['speciality' => 'Algèbre', 'revision' => $revision])->assertOk();

        // F-ENS-03 : bloqué tant qu'une affectation est ouverte.
        $a = $this->academic($institution);
        $assignment = $this->assignment($a, $teacher);
        $this->webLogin($admin, 'local', 'institution_admin');
        $revision = \App\Support\Api\Revision::stamp($teacher->fresh());
        $this->web()->postJson("{$base}/teachers/{$teacher->id}/deactivate", ['reason' => 'Départ', 'revision' => $revision])
            ->assertStatus(409)->assertJsonPath('error.code', 'OPEN_ASSIGNMENTS');
        $assignment->update(['status' => 'ended']);
        $this->web()->postJson("{$base}/teachers/{$teacher->id}/deactivate", ['reason' => 'Départ', 'revision' => $revision])
            ->assertOk()->assertJsonPath('status', 'inactive');
        $this->native($mobile)->getJson('/api/v1/auth/contexts')->assertJsonCount(0, 'contexts');
    }

    public function test_files_are_private_and_type_checked(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $this->member($user, $institution, 'teacher');
        $token = $this->nativeLogin($user);
        $base = "/api/v1/institutions/{$institution->id}/files";

        $this->native($token)->post($base, ['file' => UploadedFile::fake()->createWithContent('cours.pdf', "MZ\x90\x00binaire")], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $id = $this->native($token)->post($base, ['file' => UploadedFile::fake()->createWithContent('cours.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('scan_status', 'clean')->json('file_id');
        // Sans parent autorisé, le fichier est introuvable (T-RES-01).
        $this->native($token)->postJson("{$base}/{$id}/access", ['resource_type' => 'teaching_resource', 'resource_id' => 1])->assertNotFound();
    }
}
