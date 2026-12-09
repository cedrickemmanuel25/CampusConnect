<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table applications [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class JobApplication extends BaseModel
{
    protected $table = 'applications';

    protected function casts(): array
    {
        return [
            'profile_snapshot' => 'array',
            'consent_at' => 'immutable_datetime',
        ];
    }

    /** offer_id → offers.id */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class, 'offer_id');
    }

    /** user_id → users.id */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** resume_id → resumes.id */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class, 'resume_id');
    }
}
