<?php

namespace App\Models;


/**
 * Table commercial_plans [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class CommercialPlan extends BaseModel
{
    protected $table = 'commercial_plans';

    protected function casts(): array
    {
        return [
            'pricing_data' => 'array',
            'modules' => 'array',
            'revision' => 'integer',
        ];
    }
}
