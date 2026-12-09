<?php

namespace App\Support\Api;

use Illuminate\Database\Eloquent\Model;

/**
 * Contrôle optimiste par révision (§11.3 : « les modifications concurrentes utilisent une révision
 * ou If-Match » ; 409 et nouvelle lecture si la révision est obsolète). À appeler sur une ligne
 * verrouillée (lockForUpdate) dans la transaction.
 */
final class Revision
{
    public static function check(Model $model, int|string|null $expected, string $column = 'revision'): void
    {
        $current = (int) $model->getAttribute($column);
        if ($expected === null || (int) $expected !== $current) {
            throw ApiException::revisionConflict($current);
        }
    }

    /**
     * Révision dérivée de updated_at (microsecondes) pour les tables du MLD sans colonne revision
     * (institutions, institution_users, institution_settings…) : même contrat 409 côté client.
     */
    public static function stamp(Model $model): int
    {
        return (int) $model->updated_at?->format('Uu');
    }

    public static function checkStamp(Model $model, int|string|null $expected): void
    {
        $current = self::stamp($model);
        if ($expected === null || (int) $expected !== $current) {
            throw ApiException::revisionConflict($current);
        }
    }

    public static function bump(Model $model, string $column = 'revision'): void
    {
        $model->setAttribute($column, (int) $model->getAttribute($column) + 1);
    }
}
