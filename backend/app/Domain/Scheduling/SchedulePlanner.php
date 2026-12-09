<?php

namespace App\Domain\Scheduling;

use App\Models\CampusTravelTime;
use App\Models\ClassCampus;
use App\Models\ClassGroup;
use App\Models\Classroom;
use App\Models\ClassroomCampus;
use App\Models\CourseAssignment;
use App\Models\Schedule;
use App\Models\Teacher;
use App\Support\Api\ApiException;
use Carbon\CarbonImmutable;

/**
 * Contrôle concurrent des créneaux (§10.6, RG-05, RG-23).
 * - intervalle semi-ouvert [début, fin[ ; chevauchement si début A < fin B et début B < fin A ;
 * - contrôle par enseignant, groupe et salle, examens compris ; une séance annulée ne réserve rien ;
 * - verrouillage dans l'ordre déterministe institution → enseignant → groupe → salle, dans la
 *   transaction qui enregistre la séance (deux demandes concurrentes ne peuvent aboutir toutes deux) ;
 * - délai de déplacement entre sites (campus_travel_times) pour l'enseignant et le groupe.
 */
final class SchedulePlanner
{
    public const ACTIVE = ['draft', 'published'];

    /** Verrouille les ressources (à appeler dans la transaction), y compris les précédentes lors d'un déplacement. */
    public static function lock(CourseAssignment $assignment, ?int $classroomId, ?int $previousClassroomId = null): void
    {
        $i = $assignment->institution_id;
        Teacher::query()->where('institution_id', $i)->whereKey($assignment->teacher_id)->lockForUpdate()->first();
        ClassGroup::query()->where('institution_id', $i)->whereKey($assignment->class_id)->lockForUpdate()->first();
        $rooms = array_values(array_unique(array_filter([$classroomId, $previousClassroomId])));
        sort($rooms);
        foreach ($rooms as $room) {
            Classroom::query()->where('institution_id', $i)->whereKey($room)->lockForUpdate()->first();
        }
    }

    public static function assertFree(CourseAssignment $assignment, ?int $classroomId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId = null): void
    {
        $i = $assignment->institution_id;
        $base = fn () => Schedule::query()->from('schedules')->where('schedules.institution_id', $i)
            ->whereIn('schedules.status', self::ACTIVE)
            ->when($ignoreId, fn ($q) => $q->where('schedules.id', '<>', $ignoreId));
        $overlap = fn ($q) => $q->where('schedules.starts_at', '<', $end)->where('schedules.ends_at', '>', $start);
        $fields = [];

        if ($classroomId !== null && $overlap($base())->where('classroom_id', $classroomId)->exists()) {
            $fields['classroom_id'] = ['Salle déjà occupée sur ce créneau.'];
        }
        $byAssignment = fn (string $column, int $value) => $base()
            ->join('course_assignments as ca', fn ($j) => $j->on('ca.id', '=', 'schedules.assignment_id')->on('ca.institution_id', '=', 'schedules.institution_id'))
            ->where("ca.{$column}", $value);
        if ($overlap($byAssignment('teacher_id', $assignment->teacher_id))->exists()) {
            $fields['teacher'] = ['Enseignant déjà occupé sur ce créneau.'];
        }
        if ($overlap($byAssignment('class_id', $assignment->class_id))->exists()) {
            $fields['class'] = ['Groupe déjà occupé sur ce créneau.'];
        }
        if ($fields !== []) {
            throw ApiException::conflict('SCHEDULE_CONFLICT', 'Le créneau est déjà occupé.', $fields + ['starts_at' => ['Choisir un autre intervalle.']]);
        }

        // Délai de déplacement entre sites (RG-23) : séances voisines de l'enseignant ou du groupe.
        $campus = self::campusOf($i, $classroomId, $assignment->class_id);
        if ($campus === null) {
            return;
        }
        foreach (['teacher_id' => $assignment->teacher_id, 'class_id' => $assignment->class_id] as $column => $value) {
            $neighbours = $byAssignment($column, $value)
                ->where('schedules.starts_at', '<', $end->addDay())->where('schedules.ends_at', '>', $start->subDay())
                ->get(['schedules.*', 'ca.class_id as ca_class_id']);
            foreach ($neighbours as $other) {
                $otherCampus = self::campusOf($i, $other->classroom_id, (int) $other->ca_class_id);
                if ($otherCampus === null || $otherCampus === $campus) {
                    continue;
                }
                $minutes = CampusTravelTime::query()->where('institution_id', $i)
                    ->where(fn ($q) => $q->where(['from_campus_id' => $otherCampus, 'to_campus_id' => $campus])
                        ->orWhere(fn ($w) => $w->where(['from_campus_id' => $campus, 'to_campus_id' => $otherCampus])))
                    ->max('minutes');
                if ($minutes === null) {
                    continue;
                }
                $gap = (int) abs($other->ends_at <= $start
                    ? $other->ends_at->diffInMinutes($start)
                    : $end->diffInMinutes($other->starts_at));
                if ($gap < $minutes) {
                    throw ApiException::conflict('TRAVEL_CONFLICT', 'Délai de déplacement entre sites insuffisant.', [
                        'starts_at' => ["Prévoir au moins {$minutes} minutes entre les deux sites."],
                    ]);
                }
            }
        }
    }

    /** Site d'une séance : celui de la salle, sinon le site principal du groupe (RG-22). */
    public static function campusOf(int $institutionId, ?int $classroomId, int $classId): ?int
    {
        if ($classroomId !== null) {
            $campus = ClassroomCampus::query()->where('institution_id', $institutionId)->where('classroom_id', $classroomId)->value('campus_id');
            if ($campus !== null) {
                return (int) $campus;
            }
        }
        $campus = ClassCampus::query()->where('institution_id', $institutionId)->where('class_id', $classId)->value('campus_id');

        return $campus !== null ? (int) $campus : null;
    }
}
