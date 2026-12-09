<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table conversation_members [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ConversationMember extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'conversation_members';

    protected function casts(): array
    {
        return [
            'last_read_at' => 'immutable_datetime',
        ];
    }

    /** conversation_id → conversations.id */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** membership_id → institution_users.id */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
