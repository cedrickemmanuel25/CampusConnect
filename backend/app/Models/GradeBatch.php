<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table grade_batches [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class GradeBatch extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'grade_batches';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'submitted_by' => 'integer',
            'validated_by' => 'integer',
            'validated_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** assessment_id → assessments.id */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    /** submitted_by → institution_users.id */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'submitted_by');
    }

    /** validated_by → institution_users.id */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'validated_by');
    }
}
