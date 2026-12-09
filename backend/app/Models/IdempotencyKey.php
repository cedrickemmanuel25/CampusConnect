<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table idempotency_keys [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class IdempotencyKey extends BaseModel
{
    protected $table = 'idempotency_keys';

    protected function casts(): array
    {
        return [
            'response_data' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** user_id → users.id */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
