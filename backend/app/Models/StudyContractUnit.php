<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table study_contract_units [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class StudyContractUnit extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'study_contract_units';

    protected function casts(): array
    {
        return [
        ];
    }

    /** contract_id → study_contracts.id */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(StudyContract::class, 'contract_id');
    }

    /** unit_id → teaching_units.id */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(TeachingUnit::class, 'unit_id');
    }
}
