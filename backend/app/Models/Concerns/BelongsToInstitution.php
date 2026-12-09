<?php

namespace App\Models\Concerns;

use App\Models\Institution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table locale [L] : chaque ligne appartient à une institution (MLD §13.4, RG-01).
 *
 * La résolution de route est bornée à l'institution de l'URL /institutions/{institution}/… :
 * un objet d'un autre établissement est introuvable (404, pas de divulgation — §11.3).
 */
trait BelongsToInstitution
{
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    public function scopeForInstitution(Builder $query, int|Institution $institution): Builder
    {
        $id = $institution instanceof Institution ? $institution->getKey() : $institution;

        return $query->where($this->qualifyColumn('institution_id'), $id);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if (! ctype_digit((string) $value)) {
            return null;
        }

        $institution = request()->route('institution');
        $institutionId = $institution instanceof Institution ? $institution->getKey() : $institution;

        $query = $this->newQuery()->where($field ?? $this->getRouteKeyName(), $value);
        if ($institutionId === null) {
            // Une table locale n'est jamais exposée hors d'une route d'institution.
            return null;
        }

        return $query->where($this->qualifyColumn('institution_id'), $institutionId)->first();
    }
}
