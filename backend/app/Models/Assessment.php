<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table assessments [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Assessment extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'assessments';

    protected function casts(): array
    {
        return [
            'max_score' => 'decimal:3',
            'weight' => 'decimal:3',
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
        ];
    }

    /** assignment_id → course_assignments.id */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CourseAssignment::class, 'assignment_id');
    }

    /** schedule_id → schedules.id */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }
}
