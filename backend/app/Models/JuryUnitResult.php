<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table jury_unit_results [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class JuryUnitResult extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'jury_unit_results';

    protected function casts(): array
    {
        return [
            'score' => 'decimal:3',
            'credits_acquired' => 'decimal:3',
            'source_snapshot' => 'array',
        ];
    }

    /** decision_id → jury_decisions.id */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(JuryDecision::class, 'decision_id');
    }

    /** unit_id → teaching_units.id */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(TeachingUnit::class, 'unit_id');
    }
}
