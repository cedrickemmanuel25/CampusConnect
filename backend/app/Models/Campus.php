<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table campuses [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Campus extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'campuses';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
        ];
    }
}
