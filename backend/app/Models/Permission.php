<?php

namespace App\Models;


/**
 * Table permissions [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Permission extends BaseModel
{
    protected $table = 'permissions';

    protected function casts(): array
    {
        return [
        ];
    }
}
