<?php

namespace App\Domain\Grading;

use App\Support\Api\ApiException;

/**
 * Moteur de calcul paramétré par un règlement versionné et approuvé (§10.5, §10.9, RG-07, RG-27 à
 * RG-29). Aucune valeur nationale n'est codée en dur : seuils, compensation, traitement des
 * absences et arrondi proviennent de rule_data (décision D04 / D14 à arrêter par le pilote).
 *
 * rule_data (proposition de schéma, à valider) :
 * {
 *   "scale": 20,                                   // échelle de normalisation (note /20)
 *   "absence": "block" | "zero",                   // absence non justifiée : bloque ou vaut 0
 *   "exempt": "exclude",                           // dispense : évaluation exclue du calcul
 *   "unit_pass_threshold": 10,                     // validation d'une UE (null = pas de seuil défini)
 *   "compensation": {"enabled": false, "threshold": 10},
 *   "rounding": {"decimals": 2, "mode": "half_up"}, // appliqué au seul résultat final
 *   "jury": {"quorum": 2, "decision_codes": {"pass": "...", "fail": "...", "review": "..."}}, // délibération
 *   "retake": {"mode": "replace" | "best"},       // rattrapage : remplacement ou meilleure note
 *   "meta": {"effective_year_id": 1, "source_reference": "..."} // ajouté par l'API (pas de colonne MLD)
 * }
 * Précision intermédiaire conservée ; l'arrondi n'intervient qu'à l'étape finale (§10.5).
 * Une donnée manquante bloque le calcul concerné au lieu d'être transformée en zéro.
 */
final class Calculator
{
    public const OK = 'ok';

    public const BLOCKED = 'blocked';

    public const NO_DATA = 'no_data';

    /** Valide la structure d'un règlement avant enregistrement ou approbation. */
    public static function validateRule(array $rule): void
    {
        $errors = [];
        if (! isset($rule['scale']) || ! is_numeric($rule['scale']) || $rule['scale'] <= 0) {
            $errors['rule_data.scale'] = ['Échelle strictement positive requise.'];
        }
        if (! in_array($rule['absence'] ?? null, ['block', 'zero'], true)) {
            $errors['rule_data.absence'] = ['Valeurs admises : block, zero.'];
        }
        if (isset($rule['unit_pass_threshold']) && (! is_numeric($rule['unit_pass_threshold']) || $rule['unit_pass_threshold'] < 0)) {
            $errors['rule_data.unit_pass_threshold'] = ['Seuil positif ou nul attendu.'];
        }
        if (isset($rule['compensation']) && (! is_array($rule['compensation']) || ! is_bool($rule['compensation']['enabled'] ?? null))) {
            $errors['rule_data.compensation'] = ['Objet {enabled: bool, threshold: nombre} attendu.'];
        }
        if (! empty($rule['compensation']['enabled']) && ! is_numeric($rule['compensation']['threshold'] ?? null)) {
            $errors['rule_data.compensation.threshold'] = ['Seuil de compensation requis.'];
        }
        if (isset($rule['rounding']) && (! is_int($rule['rounding']['decimals'] ?? null) || $rule['rounding']['decimals'] < 0 || $rule['rounding']['decimals'] > 6)) {
            $errors['rule_data.rounding.decimals'] = ['Entier entre 0 et 6.'];
        }
        // Délibération (RG-27) : quorum, codes de décision de l'établissement, rattrapage.
        if (isset($rule['jury']) && (! is_array($rule['jury']) || (isset($rule['jury']['quorum']) && (! is_int($rule['jury']['quorum']) || $rule['jury']['quorum'] < 1)))) {
            $errors['rule_data.jury.quorum'] = ['Entier supérieur ou égal à 1.'];
        }
        if (isset($rule['jury']['decision_codes']) && (! is_array($rule['jury']['decision_codes'])
            || array_diff(array_keys($rule['jury']['decision_codes']), ['pass', 'fail', 'review']) !== []
            || array_filter($rule['jury']['decision_codes'], fn ($c) => ! is_string($c) || $c === '' || strlen($c) > 32) !== [])) {
            $errors['rule_data.jury.decision_codes'] = ['Objet {pass, fail, review} de codes (32 caractères max).'];
        }
        if (isset($rule['retake']) && ! in_array($rule['retake']['mode'] ?? null, ['replace', 'best'], true)) {
            $errors['rule_data.retake.mode'] = ['Valeurs admises : replace, best.'];
        }
        if ($errors !== []) {
            throw ApiException::rule('RULE_INVALID', 'Le règlement de calcul est incomplet ou invalide.', $errors);
        }
    }

    /**
     * Moyenne d'une matière : somme(note normalisée × poids) / somme(poids).
     *
     * @param  list<array{score: float|string|null, absence_status: string, max_score: float|string, weight: float|string}>  $evaluations
     * @return array{status: string, value: ?float, reason: ?string}
     */
    public static function subjectAverage(array $evaluations, array $rule): array
    {
        $scale = (float) $rule['scale'];
        $sum = 0.0;
        $weights = 0.0;
        foreach ($evaluations as $e) {
            $weight = (float) $e['weight'];
            switch ($e['absence_status']) {
                case 'none':
                    if ($e['score'] === null) {
                        return ['status' => self::BLOCKED, 'value' => null, 'reason' => 'missing_score'];
                    }
                    $sum += $scale * (float) $e['score'] / (float) $e['max_score'] * $weight;
                    $weights += $weight;
                    break;
                case 'absent':
                    if (($rule['absence'] ?? 'block') !== 'zero') {
                        return ['status' => self::BLOCKED, 'value' => null, 'reason' => 'absence'];
                    }
                    $weights += $weight;
                    break;
                case 'exempt':
                    break; // dispense : exclue
                default: // 'missing' ou statut inconnu : donnée manquante
                    return ['status' => self::BLOCKED, 'value' => null, 'reason' => 'missing'];
            }
        }
        if ($weights <= 0) {
            return ['status' => self::NO_DATA, 'value' => null, 'reason' => null];
        }

        return ['status' => self::OK, 'value' => $sum / $weights, 'reason' => null];
    }

    /**
     * Moyenne d'UE pondérée par les coefficients des matières (§10.9 : (12×2 + 9) / 3 = 11).
     *
     * @param  list<array{status: string, value: ?float, coefficient: float|string}>  $subjects
     * @return array{status: string, value: ?float}
     */
    public static function unitAverage(array $subjects): array
    {
        $sum = 0.0;
        $coefficients = 0.0;
        foreach ($subjects as $s) {
            if ($s['status'] !== self::OK) {
                return ['status' => $s['status'] === self::NO_DATA ? self::NO_DATA : self::BLOCKED, 'value' => null];
            }
            $sum += $s['value'] * (float) $s['coefficient'];
            $coefficients += (float) $s['coefficient'];
        }

        return $coefficients > 0 ? ['status' => self::OK, 'value' => $sum / $coefficients] : ['status' => self::NO_DATA, 'value' => null];
    }

    /**
     * Résultat d'une période : UE acquises selon seuil, compensation éventuelle par la moyenne
     * pondérée par les crédits (§10.9 : (11×6 + 8×4) / 10 = 9,8).
     *
     * @param  list<array{unit_id: int, status: string, value: ?float, credits: float}>  $units
     * @return array{status: string, average: ?float, credits_total: float, credits_acquired: float, units: list<array>}
     */
    public static function period(array $units, array $rule): array
    {
        $threshold = isset($rule['unit_pass_threshold']) ? (float) $rule['unit_pass_threshold'] : null;
        $blocked = false;
        $weighted = 0.0;
        $credits = 0.0;
        $results = [];
        foreach ($units as $u) {
            $credits += (float) $u['credits'];
            if ($u['status'] !== self::OK) {
                $blocked = true;
                $results[] = $u + ['outcome' => 'pending', 'credits_acquired' => 0.0];

                continue;
            }
            $weighted += $u['value'] * (float) $u['credits'];
            $acquired = $threshold !== null && $u['value'] >= $threshold;
            $results[] = $u + ['outcome' => $threshold === null ? 'no_rule' : ($acquired ? 'acquired' : 'not_acquired'),
                'credits_acquired' => $acquired ? (float) $u['credits'] : 0.0];
        }
        $average = (! $blocked && $credits > 0) ? $weighted / $credits : null;

        $compensation = $rule['compensation'] ?? ['enabled' => false];
        if ($average !== null && ! empty($compensation['enabled']) && $average >= (float) $compensation['threshold']) {
            foreach ($results as &$r) {
                if ($r['outcome'] === 'not_acquired') {
                    $r['outcome'] = 'compensated';
                    $r['credits_acquired'] = (float) $r['credits'];
                }
            }
            unset($r);
        }

        return [
            'status' => $blocked ? self::BLOCKED : ($credits > 0 ? self::OK : self::NO_DATA),
            'average' => $average === null ? null : self::round($average, $rule),
            'credits_total' => $credits,
            'credits_acquired' => array_sum(array_column($results, 'credits_acquired')),
            'units' => array_map(fn ($r) => array_merge($r, ['value' => $r['value'] === null ? null : self::round($r['value'], $rule)]), $results),
        ];
    }

    /** Arrondi final selon le règlement ; sans règle d'arrondi, précision conservée (6 décimales). */
    public static function round(float $value, array $rule): float
    {
        $decimals = $rule['rounding']['decimals'] ?? null;

        return $decimals === null ? round($value, 6) : round($value, $decimals, PHP_ROUND_HALF_UP);
    }
}
