<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table moderation_reports [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ModerationReport extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'moderation_reports';

    protected function casts(): array
    {
        return [
            'assigned_to' => 'integer',
        ];
    }

    /** reporter_id → institution_users.id */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'reporter_id');
    }

    /** assigned_to → institution_users.id */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assigned_to');
    }
}
