<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table event_registrations [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class EventRegistration extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'event_registrations';

    protected function casts(): array
    {
        return [
        ];
    }

    /** event_id → events.id */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CampusEvent::class, 'event_id');
    }

    /** membership_id → institution_users.id */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
