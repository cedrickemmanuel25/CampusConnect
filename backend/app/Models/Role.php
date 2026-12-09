<?php

namespace App\Models;


/**
 * Table roles [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Role extends BaseModel
{
    protected $table = 'roles';

    protected function casts(): array
    {
        return [
        ];
    }
}
