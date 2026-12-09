<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table document_events [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class DocumentEvent extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'document_events';

    protected function casts(): array
    {
        return [
        ];
    }

    /** document_id → official_documents.id */
    public function document(): BelongsTo
    {
        return $this->belongsTo(OfficialDocument::class, 'document_id');
    }

    /** actor_id → institution_users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }
}
