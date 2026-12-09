<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table class_campuses [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ClassCampus extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'class_campuses';

    protected function casts(): array
    {
        return [
        ];
    }

    /** class_id → classes.id */
    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_id');
    }

    /** campus_id → campuses.id */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }
}
