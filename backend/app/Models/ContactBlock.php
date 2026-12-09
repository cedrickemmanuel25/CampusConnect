<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table contact_blocks [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ContactBlock extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'contact_blocks';

    protected function casts(): array
    {
        return [
        ];
    }

    /** blocker_id → institution_users.id */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'blocker_id');
    }

    /** blocked_id → institution_users.id */
    public function blocked(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'blocked_id');
    }
}
