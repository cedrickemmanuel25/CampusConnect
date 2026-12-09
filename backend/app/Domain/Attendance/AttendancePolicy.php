<?php

namespace App\Domain\Attendance;

use App\Models\InstitutionSetting;

/**
 * Calcul d'assiduité (§10.8, RG-24 à RG-26). Politique locale ; par défaut proposé par le cahier :
 * taux = (présents + retards comptés présents) / séances renseignées non annulées × 100, absences
 * justifiées dans le dénominateur. Séance annulée et ligne non renseignée exclues du dénominateur
 * et comptées à part. Aucune sanction automatique.
 *
 * Exemple de recette : 10 séances, 1 annulée, 1 non renseignée, 5 présences, 1 retard, 1 absence
 * justifiée, 1 injustifiée → 6 / 8 = 75 %.
 */
final class AttendancePolicy
{
    public const STATUSES = ['present', 'late', 'absent', 'excused', 'unknown'];

    /** Statuts saisis par l'enseignant : « justifiée » relève de la validation (F-ASS-01). */
    public const TEACHER_STATUSES = ['present', 'late', 'absent', 'unknown'];

    public static function for(int $institutionId): array
    {
        $settings = InstitutionSetting::query()->where('institution_id', $institutionId)->value('settings');
        $settings = is_string($settings) ? json_decode($settings, true) : ($settings ?? []);

        return array_merge([
            'late_counts_as_present' => true,
            'excused_in_denominator' => true,
            'justification_days' => null,
            'alert_threshold' => null,
        ], $settings['attendance_policy'] ?? []);
    }

    /**
     * @param  array<string, int>  $counts  present, late, absent, excused, unknown, cancelled
     * @return array{rate: ?float, numerator: int, denominator: int, excluded: array{cancelled: int, not_recorded: int}}
     */
    public static function rate(array $counts, array $policy): array
    {
        $c = fn (string $k) => (int) ($counts[$k] ?? 0);
        $numerator = $c('present') + ($policy['late_counts_as_present'] ? $c('late') : 0);
        $denominator = $c('present') + $c('late') + $c('absent') + ($policy['excused_in_denominator'] ? $c('excused') : 0);

        return [
            'rate' => $denominator > 0 ? round($numerator * 100 / $denominator, 2) : null,
            'numerator' => $numerator,
            'denominator' => $denominator,
            'excluded' => ['cancelled' => $c('cancelled'), 'not_recorded' => $c('unknown')],
        ];
    }
}
