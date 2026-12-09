<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table classrooms [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Classroom extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'classrooms';

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }
}
