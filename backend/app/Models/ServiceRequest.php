<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table service_requests [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ServiceRequest extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'service_requests';

    protected function casts(): array
    {
        return [
            'assigned_to' => 'integer',
            'appointment_at' => 'immutable_datetime',
        ];
    }

    /** service_type_id → service_types.id */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class, 'service_type_id');
    }

    /** requester_id → institution_users.id */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requester_id');
    }

    /** assigned_to → institution_users.id */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assigned_to');
    }

    /** result_file_id → files.id */
    public function resultFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'result_file_id');
    }
}
