<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table campus_travel_times [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class CampusTravelTime extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'campus_travel_times';

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
        ];
    }

    /** from_campus_id → campuses.id */
    public function fromCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'from_campus_id');
    }

    /** to_campus_id → campuses.id */
    public function toCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'to_campus_id');
    }
}
