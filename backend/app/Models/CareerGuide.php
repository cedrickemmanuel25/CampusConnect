<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table career_guides [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class CareerGuide extends BaseModel
{
    protected $table = 'career_guides';

    protected function casts(): array
    {
        return [
        ];
    }

    /** author_id → users.id */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
