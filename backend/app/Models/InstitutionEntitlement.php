<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table institution_entitlements [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class InstitutionEntitlement extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'institution_entitlements';

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'storage_limit_bytes' => 'integer',
            'seat_limit' => 'integer',
            'effective_at' => 'immutable_datetime',
            'revision' => 'integer',
        ];
    }
}
