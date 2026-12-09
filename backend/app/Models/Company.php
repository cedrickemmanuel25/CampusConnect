<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table companies [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Company extends BaseModel
{
    protected $table = 'companies';

    protected function casts(): array
    {
        return [
            'verified_by' => 'integer',
            'verified_at' => 'immutable_datetime',
        ];
    }

    /** verified_by → users.id */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
