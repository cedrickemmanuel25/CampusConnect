<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table grades [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Grade extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'grades';

    protected function casts(): array
    {
        return [
            'score' => 'decimal:3',
            'revision' => 'integer',
            'entered_by' => 'integer',
        ];
    }

    /** batch_id → grade_batches.id */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(GradeBatch::class, 'batch_id');
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    /** entered_by → institution_users.id */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'entered_by');
    }
}
