<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table grading_rules [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class GradingRule extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'grading_rules';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'rule_data' => 'array',
        ];
    }

    /** curriculum_id → curricula.id */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
