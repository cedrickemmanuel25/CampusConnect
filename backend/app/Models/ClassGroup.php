<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table classes [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ClassGroup extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'classes';

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }

    /** year_id → academic_years.id */
    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'year_id');
    }

    /** curriculum_id → curricula.id */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
