<?php

namespace App\Domain\Notifications;

use App\Domain\Access\LocalScope;
use Illuminate\Support\Facades\DB;

/** Destinataires (comptes) d'un événement métier : la cible réapplique toujours les permissions (RG-11). */
final class Recipients
{
    /** @return list<int> comptes des étudiants inscrits (actifs) dans un groupe */
    public static function classStudents(int $institutionId, int $classId): array
    {
        return DB::table('enrollments')
            ->join('students', fn ($j) => $j->on('students.id', '=', 'enrollments.student_id')->on('students.institution_id', '=', 'enrollments.institution_id'))
            ->join('institution_users', 'institution_users.id', '=', 'students.membership_id')
            ->where('enrollments.institution_id', $institutionId)->where('enrollments.class_id', $classId)
            ->where('enrollments.status', LocalScope::ENROLLMENT_ACTIVE)->where('institution_users.status', 'active')
            ->distinct()->pluck('institution_users.user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    public static function enrollmentUsers(int $institutionId, array $enrollmentIds): array
    {
        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('institution_users', 'institution_users.id', '=', 'students.membership_id')
            ->where('enrollments.institution_id', $institutionId)->whereIn('enrollments.id', $enrollmentIds)
            ->distinct()->pluck('institution_users.user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    public static function teacherUser(int $institutionId, int $teacherId): array
    {
        return DB::table('teachers')->join('institution_users', 'institution_users.id', '=', 'teachers.membership_id')
            ->where('teachers.institution_id', $institutionId)->where('teachers.id', $teacherId)
            ->pluck('institution_users.user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    public static function memberships(array $membershipIds): array
    {
        return DB::table('institution_users')->whereIn('id', $membershipIds)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }
}
