<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table service_types [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ServiceType extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'service_types';

    protected function casts(): array
    {
        return [
            'requirements' => 'array',
            'active' => 'boolean',
        ];
    }
}
