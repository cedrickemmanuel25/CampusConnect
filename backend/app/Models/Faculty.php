<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table faculties [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Faculty extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'faculties';

    protected function casts(): array
    {
        return [
        ];
    }
}
