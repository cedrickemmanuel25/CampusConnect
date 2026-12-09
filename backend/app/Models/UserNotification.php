<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table notifications [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class UserNotification extends BaseModel
{
    protected $table = 'notifications';

    protected function casts(): array
    {
        return [
            'read_at' => 'immutable_datetime',
        ];
    }

    /** institution_id → institutions.id */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /** user_id → users.id */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
