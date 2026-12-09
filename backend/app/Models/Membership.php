<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table institution_users [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class Membership extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'institution_users';

    protected function casts(): array
    {
        return [
        ];
    }

    /** user_id → users.id */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
