<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table teaching_units [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class TeachingUnit extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'teaching_units';

    protected function casts(): array
    {
        return [
            'semester_number' => 'integer',
        ];
    }

    /** curriculum_id → curricula.id */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
