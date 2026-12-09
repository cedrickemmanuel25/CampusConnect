<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table conversations [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Conversation extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'conversations';

    protected function casts(): array
    {
        return [
        ];
    }

    /** group_id → community_groups.id */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'group_id');
    }
}
