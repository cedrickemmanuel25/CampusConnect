<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table result_publications [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ResultPublication extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'result_publications';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'result_data' => 'array',
            'published_at' => 'immutable_datetime',
            'published_by' => 'integer',
        ];
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    /** semester_id → semesters.id */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    /** rule_id → grading_rules.id */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(GradingRule::class, 'rule_id');
    }

    /** published_by → institution_users.id */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'published_by');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
