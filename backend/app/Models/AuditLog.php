<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table audit_logs [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AuditLog extends BaseModel
{
    protected $table = 'audit_logs';

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    /** institution_id → institutions.id */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /** actor_id → users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
