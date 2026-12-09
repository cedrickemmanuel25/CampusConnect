<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table teaching_resources [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class TeachingResource extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'teaching_resources';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'due_at' => 'immutable_datetime',
        ];
    }

    /** assignment_id → course_assignments.id */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CourseAssignment::class, 'assignment_id');
    }

    /** author_id → institution_users.id */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_id');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
