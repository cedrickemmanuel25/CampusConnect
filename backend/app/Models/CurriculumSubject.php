<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table curriculum_subjects [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class CurriculumSubject extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'curriculum_subjects';

    protected function casts(): array
    {
        return [
            'credits' => 'decimal:3',
            'coefficient' => 'decimal:3',
        ];
    }

    /** unit_id → teaching_units.id */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(TeachingUnit::class, 'unit_id');
    }

    /** subject_id → subjects.id */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
