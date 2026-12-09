<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table grade_corrections [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class GradeCorrection extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'grade_corrections';

    protected function casts(): array
    {
        return [
            'requested_by' => 'integer',
            'decided_by' => 'integer',
            'old_score' => 'decimal:3',
            'new_score' => 'decimal:3',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** grade_id → grades.id */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }

    /** requested_by → institution_users.id */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }

    /** decided_by → institution_users.id */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'decided_by');
    }
}
