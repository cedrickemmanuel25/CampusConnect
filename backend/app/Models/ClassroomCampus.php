<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table classroom_campuses [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ClassroomCampus extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'classroom_campuses';

    protected function casts(): array
    {
        return [
        ];
    }

    /** classroom_id → classrooms.id */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    /** campus_id → campuses.id */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }
}
