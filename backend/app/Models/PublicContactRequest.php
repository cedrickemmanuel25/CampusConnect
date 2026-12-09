<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table public_contact_requests [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class PublicContactRequest extends BaseModel
{
    protected $table = 'public_contact_requests';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** assignee_id → users.id */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
