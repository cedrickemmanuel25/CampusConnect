<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table jury_approvals [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class JuryApproval extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'jury_approvals';

    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
        ];
    }

    /** jury_id → jury_sessions.id */
    public function jury(): BelongsTo
    {
        return $this->belongsTo(JurySession::class, 'jury_id');
    }

    /** membership_id → institution_users.id */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    /** pv_file_id → files.id */
    public function pvFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pv_file_id');
    }
}
