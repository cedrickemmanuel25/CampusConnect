<?php

namespace App\Http\Controllers\Api\V1\Teachers;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\ClassGroup;
use App\Models\CourseAssignment;
use App\Models\CurriculumSubject;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * F-ENS-01 à F-ENS-04 : invitation et habilitation, groupes et listes, désactivation, profil.
 * Un enseignant de plusieurs écoles garde un compte et des profils distincts (T-ENS-01).
 */
class TeacherController extends ApiController
{
    private const INVITATION_DAYS = 7;

    /** Liste des profils enseignants (complément pour les affectations et l'administration). */
    public function index(Request $request): JsonResponse
    {
        $query = $this->localQuery(Teacher::class)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->with('membership.user')->orderBy('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (Teacher $t) => $this->present($t)));
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'professional_code' => ['nullable', 'string', 'max:64'],
            'speciality' => ['nullable', 'string', 'max:191'],
        ]);
        $email = mb_strtolower($data['email']);
        $i = $this->institutionId();
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($data, $email, $i, $token) {
            $user = User::query()->where('email', $email)->first();
            if ($user !== null) {
                $membership = Membership::query()->firstOrCreate(['institution_id' => $i, 'user_id' => $user->id], ['status' => Status::MEMBERSHIP_PENDING]);
                $teacher = Teacher::query()->where('institution_id', $i)->where('membership_id', $membership->id)->lockForUpdate()->first();
                if ($teacher !== null && $teacher->status === LocalScope::TEACHER_ACTIVE) {
                    throw ApiException::conflict('ALREADY_TEACHER', 'Ce compte est déjà enseignant actif dans l\'établissement.');
                }
                // Profil préparé (non actif) : activé à l'acceptation de l'invitation (F-ENS-01 étape 4).
                $teacher ??= new Teacher(['institution_id' => $i, 'membership_id' => $membership->id]);
                $teacher->fill(['professional_code' => $data['professional_code'] ?? $teacher->professional_code,
                    'speciality' => $data['speciality'] ?? $teacher->speciality, 'status' => 'pending'])->save();
            }
            $invitation = Invitation::query()->create([
                'institution_id' => $i, 'email' => $email, 'token_hash' => hash('sha256', $token),
                'role_id' => Role::query()->where('code', 'teacher')->value('id'),
                'expires_at' => now()->addDays(self::INVITATION_DAYS),
            ]);
            Audit::record('teacher.invited', 'invitation', $invitation->id, [
                'professional_code' => $data['professional_code'] ?? null, 'speciality' => $data['speciality'] ?? null,
            ], institutionId: $i);

            return $invitation;
        });

        DB::afterCommit(fn () => Notification::route('mail', $email)->notify(new InvitationLink($token, $i, self::INVITATION_DAYS)));

        return $this->created(['invitation_id' => $invitation->id, 'status' => 'sent', 'expires_at' => $invitation->expires_at]);
    }

    /** F-ENS-03 : bloque tant que des affectations ouvertes n'ont pas été réattribuées. */
    public function deactivate(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'revision' => ['required', 'integer']]);

        $teacher = DB::transaction(function () use ($data, $id) {
            /** @var Teacher $teacher */
            $teacher = $this->local(Teacher::class, $id, lock: true);
            Revision::checkStamp($teacher, $data['revision']);
            if ($teacher->status !== LocalScope::TEACHER_ACTIVE) {
                throw ApiException::conflict('INVALID_STATE', 'Ce profil n\'est pas actif.');
            }
            $open = $this->localQuery(CourseAssignment::class)->where('teacher_id', $teacher->id)
                ->where('status', LocalScope::ASSIGNMENT_ACTIVE)->pluck('id')->all();
            if ($open !== []) {
                throw ApiException::conflict('OPEN_ASSIGNMENTS', 'Réattribuez ou clôturez d\'abord les affectations ouvertes.', ['assignments' => array_map('strval', $open)]);
            }
            $teacher->status = 'inactive';
            $teacher->save();
            // Révocation du rôle enseignant dans cet établissement seulement (les autres écoles sont inchangées).
            RoleAssignment::query()->where('institution_id', $teacher->institution_id)->where('membership_id', $teacher->membership_id)
                ->where('role_id', Role::query()->where('code', 'teacher')->value('id'))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->update(['expires_at' => now(), 'updated_at' => now()]);
            Audit::record('teacher.deactivated', 'teacher', $teacher->id, [], $data['reason'], $teacher->institution_id);

            return $teacher;
        });

        return new JsonResponse(['status' => $teacher->status, 'revision' => Revision::stamp($teacher)]);
    }

    /** Correction des champs institutionnels (matricule professionnel) par l'administration. */
    public function update(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'professional_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'speciality' => ['sometimes', 'nullable', 'string', 'max:191'],
            'reason' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer'],
        ]);
        $teacher = DB::transaction(function () use ($data, $id) {
            /** @var Teacher $teacher */
            $teacher = $this->local(Teacher::class, $id, lock: true);
            Revision::checkStamp($teacher, $data['revision']);
            $teacher->fill(collect($data)->only(['professional_code', 'speciality'])->all())->save();
            Audit::record('teacher.updated', 'teacher', $teacher->id, ['fields' => array_keys($data)], $data['reason'], $teacher->institution_id);

            return $teacher;
        });

        return new JsonResponse($this->present($teacher->load('membership.user')));
    }

    /** F-ENS-02 : affectations de la période et groupes de l'enseignant du contexte. */
    public function teachingGroups(Request $request): JsonResponse
    {
        $request->validate(['semester_id' => ['nullable', 'integer']]);
        $teacher = LocalScope::teacher($this->context()) ?? throw ApiException::forbidden('Profil enseignant inactif.', 'TEACHER_INACTIVE');
        $assignments = $this->localQuery(CourseAssignment::class)->where('teacher_id', $teacher->id)
            ->where('status', LocalScope::ASSIGNMENT_ACTIVE)
            ->when($request->query('semester_id'), fn ($q, $s) => $q->where('semester_id', (int) $s))
            ->orderBy('id')->get();
        $classes = $this->localQuery(ClassGroup::class)->whereIn('id', $assignments->pluck('class_id'))->get()->keyBy('id');
        $subjects = $this->localQuery(CurriculumSubject::class)->whereIn('curriculum_subjects.id', $assignments->pluck('curriculum_subject_id'))
            ->join('subjects', 'subjects.id', '=', 'curriculum_subjects.subject_id')
            ->get(['curriculum_subjects.id', 'subjects.code', 'subjects.name'])->keyBy('id');

        return new JsonResponse([
            'assignments' => $assignments->map(fn (CourseAssignment $a) => [
                'id' => $a->id, 'class_id' => $a->class_id, 'semester_id' => $a->semester_id, 'hours' => (float) $a->hours,
                'subject' => ['code' => $subjects[$a->curriculum_subject_id]->code ?? null, 'name' => $subjects[$a->curriculum_subject_id]->name ?? null],
            ])->all(),
            'groups' => $classes->values()->map(fn (ClassGroup $c) => [
                'id' => $c->id, 'code' => $c->code, 'year_id' => $c->year_id,
                'enrolled_count' => Enrollment::query()->where('institution_id', $c->institution_id)->where('class_id', $c->id)
                    ->where('status', LocalScope::ENROLLMENT_ACTIVE)->count(),
            ])->all(),
        ]);
    }

    /** F-ENS-02 : liste des inscrits d'une affectation — enseignant affecté uniquement (T-ENS-02). */
    public function roster(int $institution, string $id): JsonResponse
    {
        $assignment = ctype_digit($id) ? LocalScope::assignedTeacherAssignment($this->context(), (int) $id) : null;
        if ($assignment === null) {
            throw ApiException::notFound();
        }
        $enrollments = Enrollment::query()->where('enrollments.institution_id', $assignment->institution_id)
            ->where('class_id', $assignment->class_id)->where('enrollments.status', LocalScope::ENROLLMENT_ACTIVE)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.last_name')->orderBy('students.first_name')
            ->get(['enrollments.*', 'students.matricule', 'students.first_name', 'students.last_name']);

        // Informations scolaires strictement utiles ; contrat pédagogique respecté (RG-20).
        return new JsonResponse(['enrollments' => $enrollments
            ->filter(fn (Enrollment $e) => LocalScope::enrollmentCoversSubject($e, $assignment->curriculum_subject_id))
            ->map(fn ($e) => [
                'enrollment_id' => $e->id, 'matricule' => $e->matricule, 'first_name' => $e->first_name, 'last_name' => $e->last_name,
            ])->values()->all()]);
    }

    /** F-ENS-04 : l'enseignant modifie sa spécialité ; le matricule professionnel reste protégé. */
    public function updateOwnProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'speciality' => ['required', 'nullable', 'string', 'max:191'],
            'professional_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'revision' => ['required', 'integer'],
        ]);
        $teacher = DB::transaction(function () use ($data) {
            $teacher = LocalScope::teacher($this->context()) ?? throw ApiException::forbidden('Profil enseignant inactif.', 'TEACHER_INACTIVE');
            $teacher = Teacher::query()->lockForUpdate()->find($teacher->id);
            Revision::checkStamp($teacher, $data['revision']);
            if (array_key_exists('professional_code', $data) && $data['professional_code'] !== $teacher->professional_code) {
                throw ApiException::forbidden('Le matricule professionnel est modifié par l\'administration (demande administrative).', 'FIELD_PROTECTED');
            }
            $teacher->speciality = $data['speciality'];
            $teacher->save();
            Audit::record('teacher.profile.updated', 'teacher', $teacher->id, ['fields' => ['speciality']], institutionId: $teacher->institution_id);

            return $teacher;
        });

        return new JsonResponse(['profile' => $this->present($teacher->load('membership.user')), 'revision' => Revision::stamp($teacher)]);
    }

    private function present(Teacher $t): array
    {
        $user = $t->membership?->user;

        return [
            'id' => $t->id, 'membership_id' => $t->membership_id, 'status' => $t->status,
            'professional_code' => $t->professional_code, 'speciality' => $t->speciality,
            'first_name' => $user?->first_name, 'last_name' => $user?->last_name, 'revision' => Revision::stamp($t),
        ];
    }
}
