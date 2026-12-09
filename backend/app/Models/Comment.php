<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table comments [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Comment extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'comments';

    protected function casts(): array
    {
        return [
        ];
    }

    /** post_id → posts.id */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    /** author_id → institution_users.id */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_id');
    }
}
