<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table institution_settings [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class InstitutionSetting extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'institution_settings';

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }
}
