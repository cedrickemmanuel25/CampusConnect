<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table study_contracts [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class StudyContract extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'study_contracts';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'approved_by' => 'integer',
            'approved_at' => 'immutable_datetime',
        ];
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    /** campus_id → campuses.id */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    /** approved_by → institution_users.id */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'approved_by');
    }
}
