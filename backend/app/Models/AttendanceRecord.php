<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table attendance_records [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AttendanceRecord extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'attendance_records';

    protected function casts(): array
    {
        return [
            'arrived_at' => 'immutable_datetime',
            'revision' => 'integer',
        ];
    }

    /** sheet_id → attendance_sheets.id */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(AttendanceSheet::class, 'sheet_id');
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }
}
