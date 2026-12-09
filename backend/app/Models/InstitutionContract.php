<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table institution_contracts [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class InstitutionContract extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'institution_contracts';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'seat_count' => 'integer',
            'amount_xof' => 'integer',
            'revision' => 'integer',
        ];
    }

    /** plan_id → commercial_plans.id */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommercialPlan::class, 'plan_id');
    }

    /** contract_file_id → files.id */
    public function contractFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'contract_file_id');
    }
}
