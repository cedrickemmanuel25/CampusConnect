<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table events [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class CampusEvent extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'events';

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'capacity' => 'integer',
            'registration_closes_at' => 'immutable_datetime',
        ];
    }

    /** class_id → classes.id */
    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_id');
    }

    /** organizer_id → institution_users.id */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'organizer_id');
    }
}
