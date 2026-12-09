<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table academic_levels [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AcademicLevel extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'academic_levels';

    protected function casts(): array
    {
        return [
        ];
    }
}
