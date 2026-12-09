<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table enrollment_transitions [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class EnrollmentTransition extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'enrollment_transitions';

    protected function casts(): array
    {
        return [
            'effective_date' => 'date:Y-m-d',
        ];
    }

    /** student_id → students.id */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** source_enrollment_id → enrollments.id */
    public function sourceEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'source_enrollment_id');
    }

    /** target_enrollment_id → enrollments.id */
    public function targetEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'target_enrollment_id');
    }

    /** actor_id → institution_users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }

    /** evidence_file_id → files.id */
    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }
}
