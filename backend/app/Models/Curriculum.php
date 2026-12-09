<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table curricula [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Curriculum extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'curricula';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
        ];
    }

    /** program_id → programs.id */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    /** level_id → academic_levels.id */
    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'level_id');
    }
}
