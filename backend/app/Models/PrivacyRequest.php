<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table privacy_requests [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class PrivacyRequest extends BaseModel
{
    protected $table = 'privacy_requests';

    protected function casts(): array
    {
        return [
            'deadline_at' => 'immutable_datetime',
            'assigned_to' => 'integer',
            'revision' => 'integer',
        ];
    }

    /** institution_id → institutions.id */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /** assigned_to → users.id */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
