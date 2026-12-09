<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table messages [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Message extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'messages';

    protected function casts(): array
    {
        return [
        ];
    }

    /** conversation_id → conversations.id */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** sender_id → institution_users.id */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'sender_id');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
