<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table attendance_justifications [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AttendanceJustification extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'attendance_justifications';

    protected function casts(): array
    {
        return [
            'decided_by' => 'integer',
            'revision' => 'integer',
        ];
    }

    /** record_id → attendance_records.id */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    /** requester_id → institution_users.id */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requester_id');
    }

    /** decided_by → institution_users.id */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'decided_by');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
