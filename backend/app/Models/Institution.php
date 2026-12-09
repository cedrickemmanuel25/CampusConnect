<?php

namespace App\Models;


/**
 * Table institutions [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Institution extends BaseModel
{
    protected $table = 'institutions';

    protected function casts(): array
    {
        return [
        ];
    }
}
