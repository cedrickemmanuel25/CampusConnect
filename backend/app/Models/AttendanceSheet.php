<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table attendance_sheets [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AttendanceSheet extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'attendance_sheets';

    protected function casts(): array
    {
        return [
            'recorded_by' => 'integer',
            'revision' => 'integer',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    /** schedule_id → schedules.id */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }

    /** recorded_by → institution_users.id */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'recorded_by');
    }
}
