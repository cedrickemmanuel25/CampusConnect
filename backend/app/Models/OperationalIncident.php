<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table operational_incidents [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class OperationalIncident extends BaseModel
{
    protected $table = 'operational_incidents';

    protected function casts(): array
    {
        return [
            'assigned_to' => 'integer',
            'resolved_at' => 'immutable_datetime',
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
