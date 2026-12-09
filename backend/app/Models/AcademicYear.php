<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;

/**
 * Table academic_years [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AcademicYear extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'academic_years';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
        ];
    }
}
