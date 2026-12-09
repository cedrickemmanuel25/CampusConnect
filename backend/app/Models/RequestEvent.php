<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table request_events [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class RequestEvent extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'request_events';

    protected function casts(): array
    {
        return [
        ];
    }

    /** request_id → service_requests.id */
    public function requestRecord(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /** actor_id → institution_users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }
}
