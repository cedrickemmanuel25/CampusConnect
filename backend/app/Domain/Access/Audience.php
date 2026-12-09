<?php

namespace App\Domain\Access;

use Illuminate\Support\Facades\DB;

/**
 * Périmètre d'audience du contexte actif (RG-10, RG-09) : groupes annuels et programmes auxquels
 * l'acteur appartient, en tant qu'étudiant inscrit ou enseignant affecté. Sert aux annonces,
 * événements, groupes communautaires et bibliothèque.
 */
final class Audience
{
    /** @return list<int> */
    public static function classIds(ActiveContext $ctx): array
    {
        $ids = LocalScope::activeEnrollments($ctx)->pluck('class_id')->all();
        $teacher = LocalScope::teacher($ctx);
        if ($teacher !== null) {
            $ids = array_merge($ids, DB::table('course_assignments')->where('institution_id', $ctx->institutionId)
                ->where('teacher_id', $teacher->id)->where('status', LocalScope::ASSIGNMENT_ACTIVE)->pluck('class_id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** @return list<int> */
    public static function programIds(ActiveContext $ctx): array
    {
        $classes = self::classIds($ctx);
        if ($classes === []) {
            return [];
        }

        return DB::table('classes')->join('curricula', 'curricula.id', '=', 'classes.curriculum_id')
            ->whereIn('classes.id', $classes)->distinct()->pluck('curricula.program_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Comptes (users.id) des membres actifs d'une institution, ou des inscrits/enseignants d'un groupe annuel. */
    public static function userIds(int $institutionId, ?int $classId): array
    {
        if ($classId === null) {
            return DB::table('institution_users')->where('institution_id', $institutionId)->where('status', 'active')->pluck('user_id')->all();
        }
        $students = DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('institution_users as m', 'm.id', '=', 'students.membership_id')
            ->where('enrollments.institution_id', $institutionId)->where('enrollments.class_id', $classId)
            ->where('enrollments.status', LocalScope::ENROLLMENT_ACTIVE)->where('m.status', 'active')->pluck('m.user_id');
        $teachers = DB::table('course_assignments as ca')->join('teachers as t', 't.id', '=', 'ca.teacher_id')
            ->join('institution_users as m', 'm.id', '=', 't.membership_id')
            ->where('ca.institution_id', $institutionId)->where('ca.class_id', $classId)->where('ca.status', LocalScope::ASSIGNMENT_ACTIVE)
            ->where('m.status', 'active')->pluck('m.user_id');

        return $students->merge($teachers)->unique()->values()->all();
    }
}
