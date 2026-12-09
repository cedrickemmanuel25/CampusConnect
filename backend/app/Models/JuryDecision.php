<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table jury_decisions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class JuryDecision extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'jury_decisions';

    protected function casts(): array
    {
        return [
            'credits_total' => 'decimal:3',
            'source_snapshot' => 'array',
            'revision' => 'integer',
        ];
    }

    /** jury_id → jury_sessions.id */
    public function jury(): BelongsTo
    {
        return $this->belongsTo(JurySession::class, 'jury_id');
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }
}
