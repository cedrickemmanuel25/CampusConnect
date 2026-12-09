<?php

namespace Tests\Support;

use App\Domain\Status;
use App\Models\AcademicLevel;
use App\Models\AcademicYear;
use App\Models\CentralAssignment;
use App\Models\ClassGroup;
use App\Models\CourseAssignment;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Program;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingUnit;
use App\Models\User;
use Database\Seeders\RoleCatalogSeeder;
use Illuminate\Testing\TestResponse;

/**
 * Jeux d'essai des tests automatisés uniquement (base campus_connect_test réinitialisée).
 * Aucune de ces données n'est insérée dans la base de développement.
 */
trait CampusFixtures
{
    private int $seq = 0;

    private ?array $webSession = null;

    protected function seedCatalog(): void
    {
        $this->seed(RoleCatalogSeeder::class);
    }

    protected function institution(string $status = Status::INSTITUTION_ACTIVE): Institution
    {
        $n = ++$this->seq;

        return Institution::query()->create([
            'code' => "TST{$n}", 'name' => "Établissement de test {$n}", 'type' => 'universite',
            'city' => 'Abidjan', 'contact_email' => "contact{$n}@test.invalid", 'status' => $status,
        ]);
    }

    protected function user(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    /** Rattachement actif + rôle local. */
    protected function member(User $user, Institution $institution, string $roleCode, string $status = Status::MEMBERSHIP_ACTIVE): Membership
    {
        $membership = Membership::query()->firstOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $user->id],
            ['status' => $status],
        );
        RoleAssignment::query()->create([
            'institution_id' => $institution->id,
            'membership_id' => $membership->id,
            'role_id' => Role::query()->where('code', $roleCode)->value('id'),
        ]);

        return $membership;
    }

    protected function central(User $user, string $roleCode): CentralAssignment
    {
        return CentralAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => Role::query()->where('code', $roleCode)->value('id'),
        ]);
    }

    /** Connexion native (jeton) puis sélection du contexte demandé ; retourne le jeton. */
    protected function nativeLogin(User $user, ?string $scope = null, ?string $role = null, ?int $institutionId = null): string
    {
        $this->flushHeaders();
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $token = $login->json('token');
        if ($role !== null) {
            $this->selectContext($token, $scope, $role, $institutionId);
        }
        $this->resetAuth();

        return $token;
    }

    protected function selectContext(string $token, ?string $scope, string $role, ?int $institutionId = null): TestResponse
    {
        $this->resetAuth();
        $contexts = $this->native($token)->getJson('/api/v1/auth/contexts')->assertOk()->json('contexts');
        $match = collect($contexts)->first(fn ($c) => $c['role']['code'] === $role
            && ($scope === null || $c['scope'] === $scope)
            && ($institutionId === null || $c['institution_id'] === $institutionId));
        $this->assertNotNull($match, "Contexte {$role} introuvable");
        $this->resetAuth();

        return $this->native($token)->postJson('/api/v1/auth/context', ['context_id' => $match['context_id']])->assertOk();
    }

    /** Requête native : jeton Bearer, sans en-têtes de navigateur. */
    protected function native(string $token): static
    {
        $this->flushHeaders();
        // Une requête native n'a pas de session : la session Web du test est mise de côté.
        $store = $this->app['session.store'];
        if ($store->all() !== []) {
            $this->webSession = $store->all();
            $store->flush();
        }
        $this->resetAuth();

        return $this->withToken($token);
    }

    /** Requête « Web » : session Sanctum de première partie (origine du front). */
    protected function web(): static
    {
        $this->flushHeaders();
        $this->resetAuth();
        if ($this->webSession !== null) {
            $this->app['session.store']->replace($this->webSession);
            $this->webSession = null;
        }

        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    /** Session Web connectée sur un contexte donné. */
    protected function webLogin(User $user, ?string $scope = null, ?string $role = null, ?int $institutionId = null): void
    {
        $this->web()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        if ($role !== null) {
            $contexts = $this->web()->getJson('/api/v1/auth/contexts')->assertOk()->json('contexts');
            $match = collect($contexts)->first(fn ($c) => $c['role']['code'] === $role
                && ($scope === null || $c['scope'] === $scope)
                && ($institutionId === null || $c['institution_id'] === $institutionId));
            $this->assertNotNull($match, "Contexte {$role} introuvable");
            $this->web()->postJson('/api/v1/auth/context', ['context_id' => $match['context_id']])->assertOk();
        }
    }

    /** Oublie l'utilisateur mémorisé par les gardes entre deux requêtes d'un même test. */
    protected function resetAuth(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** Structure académique minimale d'un établissement (année, semestre, programme, groupe). */
    protected function academic(Institution $institution): object
    {
        $n = ++$this->seq;
        $i = $institution->id;
        $department = Department::query()->create(['institution_id' => $i, 'code' => "D{$n}", 'name' => "Département {$n}", 'status' => 'active']);
        $program = Program::query()->create(['institution_id' => $i, 'department_id' => $department->id, 'code' => "P{$n}", 'name' => "Filière {$n}", 'diploma' => 'Licence', 'status' => 'active']);
        $level = AcademicLevel::query()->create(['institution_id' => $i, 'code' => "L{$n}", 'name' => "Niveau {$n}"]);
        $year = AcademicYear::query()->create(['institution_id' => $i, 'code' => "Y{$n}", 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'active']);
        $semester = Semester::query()->create(['institution_id' => $i, 'year_id' => $year->id, 'code' => "S{$n}", 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-31']);
        $curriculum = Curriculum::query()->create(['institution_id' => $i, 'program_id' => $program->id, 'level_id' => $level->id, 'revision' => 1, 'status' => 'published']);
        $unit = TeachingUnit::query()->create(['institution_id' => $i, 'curriculum_id' => $curriculum->id, 'code' => "UE{$n}", 'name' => "Unité {$n}", 'semester_number' => 1]);
        $subject = Subject::query()->create(['institution_id' => $i, 'code' => "M{$n}", 'name' => "Matière {$n}"]);
        $cs = CurriculumSubject::query()->create(['institution_id' => $i, 'unit_id' => $unit->id, 'subject_id' => $subject->id, 'credits' => 6, 'coefficient' => 2]);
        $class = ClassGroup::query()->create(['institution_id' => $i, 'year_id' => $year->id, 'curriculum_id' => $curriculum->id, 'code' => "G{$n}", 'capacity' => 50, 'status' => 'active']);

        return (object) compact('department', 'program', 'level', 'year', 'semester', 'curriculum', 'unit', 'subject', 'cs', 'class');
    }

    protected function teacherProfile(Membership $membership): Teacher
    {
        return Teacher::query()->create(['institution_id' => $membership->institution_id, 'membership_id' => $membership->id, 'status' => 'active']);
    }

    protected function assignment(object $a, Teacher $teacher): CourseAssignment
    {
        return CourseAssignment::query()->create([
            'institution_id' => $teacher->institution_id, 'class_id' => $a->class->id, 'curriculum_subject_id' => $a->cs->id,
            'teacher_id' => $teacher->id, 'semester_id' => $a->semester->id, 'hours' => 30, 'status' => 'active',
        ]);
    }

    protected function studentRecord(Institution $institution, ?Membership $membership = null, ?string $matricule = null): Student
    {
        $n = ++$this->seq;

        return Student::query()->create([
            'institution_id' => $institution->id, 'membership_id' => $membership?->id,
            'matricule' => $matricule ?? "MAT{$n}", 'first_name' => "Prénom{$n}", 'last_name' => "Nom{$n}", 'status' => 'active',
        ]);
    }

    protected function enroll(Student $student, object $a): Enrollment
    {
        return Enrollment::query()->create([
            'institution_id' => $student->institution_id, 'student_id' => $student->id, 'class_id' => $a->class->id,
            'starts_on' => '2026-09-01', 'status' => 'active',
        ]);
    }
}
