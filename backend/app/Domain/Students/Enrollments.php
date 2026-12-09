<?php

namespace App\Domain\Students;

use App\Domain\Access\LocalScope;
use App\Models\AcademicYear;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Student;
use App\Support\Api\ApiException;

/**
 * Ouverture d'une inscription annuelle (F-ETU-02, RG-02, RG-04) — partagée par l'inscription
 * directe et par les transitions de parcours (réinscription, transfert interne, F-PAR-03).
 * À appeler dans la transaction, dossier et groupe verrouillés.
 */
final class Enrollments
{
    public static function open(Student $student, ClassGroup $class, string $startDate, ?int $ignoreEnrollmentId = null): Enrollment
    {
        $i = $student->institution_id;
        if ($student->status !== 'active') {
            throw ApiException::rule('STUDENT_INACTIVE', 'Le dossier n\'est pas actif.');
        }
        if ($class->status !== 'active') {
            // T-ORG-01 : un groupe archivé ne reçoit plus d'inscriptions.
            throw ApiException::rule('CLASS_ARCHIVED', 'Ce groupe n\'accepte plus d\'inscriptions.', ['class_id' => ['Groupe archivé.']]);
        }
        $year = AcademicYear::query()->find($class->year_id);
        if ($startDate < $year->starts_on->toDateString() || $startDate > $year->ends_on->toDateString()) {
            throw ApiException::rule('DATE_OUTSIDE_YEAR', 'La date doit appartenir à l\'année du groupe.', ['start_date' => ['Hors de l\'année académique.']]);
        }
        if (Enrollment::query()->where('institution_id', $i)->where('student_id', $student->id)->where('class_id', $class->id)
            ->where('status', LocalScope::ENROLLMENT_ACTIVE)->exists()) {
            throw ApiException::conflict('ALREADY_ENROLLED', 'Ce dossier est déjà inscrit dans ce groupe.');
        }
        if (! config('campus.enrollment.allow_multiple_per_year')) {
            // D03 (ouverte) : par défaut, une seule inscription active par année académique.
            $other = Enrollment::query()->where('enrollments.institution_id', $i)->where('student_id', $student->id)
                ->where('enrollments.status', LocalScope::ENROLLMENT_ACTIVE)
                ->when($ignoreEnrollmentId, fn ($q) => $q->where('enrollments.id', '<>', $ignoreEnrollmentId))
                ->join('classes', 'classes.id', '=', 'enrollments.class_id')->where('classes.year_id', $class->year_id)->exists();
            if ($other) {
                throw ApiException::conflict('ENROLLMENT_CONFLICT', 'Une inscription active existe déjà pour cette année.');
            }
        }
        if ($class->capacity !== null) {
            $count = Enrollment::query()->where('institution_id', $i)->where('class_id', $class->id)->where('status', LocalScope::ENROLLMENT_ACTIVE)->count();
            if ($count >= $class->capacity) {
                throw ApiException::conflict('CLASS_FULL', 'La capacité du groupe est atteinte.');
            }
        }

        return Enrollment::query()->create([
            'institution_id' => $i, 'student_id' => $student->id, 'class_id' => $class->id,
            'starts_on' => $startDate, 'status' => LocalScope::ENROLLMENT_ACTIVE,
        ]);
    }
}
