<?php

namespace App\Domain\Access;

use App\Models\CourseAssignment;
use App\Models\CurriculumSubject;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudyContract;
use App\Models\StudyContractUnit;
use App\Models\Teacher;
use Illuminate\Support\Collection;

/**
 * Périmètre de l'acteur dans son établissement (RG-01, RG-04, RG-20) : profil enseignant actif et
 * affectations, dossier étudiant et inscriptions actives. Toutes les lectures « me » et tous les
 * contrôles d'objet passent par ici : un identifiant modifié dans l'URL ne donne jamais accès à un
 * objet hors périmètre (T-ENS-02, T-MSG-01).
 */
final class LocalScope
{
    public const TEACHER_ACTIVE = 'active';

    public const ASSIGNMENT_ACTIVE = 'active';

    public const ENROLLMENT_ACTIVE = 'active';

    public static function teacher(ActiveContext $ctx): ?Teacher
    {
        if ($ctx->membershipId === null) {
            return null;
        }

        return Teacher::query()->where('institution_id', $ctx->institutionId)->where('membership_id', $ctx->membershipId)
            ->where('status', self::TEACHER_ACTIVE)->first();
    }

    public static function student(ActiveContext $ctx): ?Student
    {
        if ($ctx->membershipId === null) {
            return null;
        }

        return Student::query()->where('institution_id', $ctx->institutionId)->where('membership_id', $ctx->membershipId)->first();
    }

    /** @return Collection<int, Enrollment> inscriptions actives de l'étudiant du contexte */
    public static function activeEnrollments(ActiveContext $ctx): Collection
    {
        $student = self::student($ctx);
        if ($student === null || $student->status !== 'active') {
            return collect();
        }

        return Enrollment::query()->where('institution_id', $ctx->institutionId)->where('student_id', $student->id)
            ->where('status', self::ENROLLMENT_ACTIVE)->get();
    }

    /** Affectation active de l'enseignant du contexte, ou null (T-ORG-03). */
    public static function assignedTeacherAssignment(ActiveContext $ctx, int $assignmentId): ?CourseAssignment
    {
        $teacher = self::teacher($ctx);
        if ($teacher === null) {
            return null;
        }

        return CourseAssignment::query()->where('institution_id', $ctx->institutionId)->whereKey($assignmentId)
            ->where('teacher_id', $teacher->id)->where('status', self::ASSIGNMENT_ACTIVE)->first();
    }

    /** @return list<int> identifiants des affectations actives de l'enseignant du contexte */
    public static function teacherAssignmentIds(ActiveContext $ctx): array
    {
        $teacher = self::teacher($ctx);
        if ($teacher === null) {
            return [];
        }

        return CourseAssignment::query()->where('institution_id', $ctx->institutionId)->where('teacher_id', $teacher->id)
            ->where('status', self::ASSIGNMENT_ACTIVE)->pluck('id')->all();
    }

    /**
     * Inscription active de l'étudiant du contexte donnant droit au cours de l'affectation (RG-20 :
     * inscription valide, groupe et UE compatibles). Si un contrat pédagogique approuvé existe, l'UE
     * de la matière doit y figurer ; sans contrat, le groupe suffit (décision D12 ouverte).
     */
    public static function enrollmentForAssignment(ActiveContext $ctx, CourseAssignment $assignment): ?Enrollment
    {
        $enrollment = self::activeEnrollments($ctx)->firstWhere('class_id', $assignment->class_id);
        if ($enrollment === null) {
            return null;
        }

        return self::enrollmentCoversSubject($enrollment, $assignment->curriculum_subject_id) ? $enrollment : null;
    }

    public static function enrollmentCoversSubject(Enrollment $enrollment, int $curriculumSubjectId): bool
    {
        $contract = StudyContract::query()->where('institution_id', $enrollment->institution_id)
            ->where('enrollment_id', $enrollment->id)->where('status', 'approved')
            ->orderByDesc('revision')->first();
        if ($contract === null) {
            return true;
        }
        $unitId = CurriculumSubject::query()->where('institution_id', $enrollment->institution_id)
            ->whereKey($curriculumSubjectId)->value('unit_id');

        return StudyContractUnit::query()->where('institution_id', $enrollment->institution_id)
            ->where('contract_id', $contract->id)->where('unit_id', $unitId)->exists();
    }

    /** @return Collection<int, CourseAssignment> affectations accessibles à l'étudiant du contexte */
    public static function studentAssignments(ActiveContext $ctx, ?int $semesterId = null): Collection
    {
        $enrollments = self::activeEnrollments($ctx);
        if ($enrollments->isEmpty()) {
            return collect();
        }

        return CourseAssignment::query()->where('institution_id', $ctx->institutionId)
            ->whereIn('class_id', $enrollments->pluck('class_id'))
            ->where('status', self::ASSIGNMENT_ACTIVE)
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->get()
            ->filter(fn (CourseAssignment $a) => self::enrollmentCoversSubject($enrollments->firstWhere('class_id', $a->class_id), $a->curriculum_subject_id))
            ->values();
    }
}
