<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table posts [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Post extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'posts';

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

    /** author_id → institution_users.id */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_id');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
