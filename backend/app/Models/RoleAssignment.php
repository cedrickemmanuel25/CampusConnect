<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table role_assignments [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class RoleAssignment extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'role_assignments';

    protected function casts(): array
    {
        return [
            'scope_data' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** membership_id → institution_users.id */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    /** role_id → roles.id */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
