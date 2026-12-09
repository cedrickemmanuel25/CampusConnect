<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table programs [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Program extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'programs';

    protected function casts(): array
    {
        return [
        ];
    }

    /** department_id → departments.id */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
