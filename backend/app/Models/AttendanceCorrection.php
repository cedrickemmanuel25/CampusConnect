<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table attendance_corrections [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class AttendanceCorrection extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'attendance_corrections';

    protected function casts(): array
    {
        return [
            'requested_by' => 'integer',
            'decided_by' => 'integer',
            'revision' => 'integer',
        ];
    }

    /** record_id → attendance_records.id */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    /** requested_by → institution_users.id */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by');
    }

    /** decided_by → institution_users.id */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'decided_by');
    }

    /** evidence_file_id → files.id */
    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }
}
