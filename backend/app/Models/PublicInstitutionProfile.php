<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table public_institution_profiles [G] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class PublicInstitutionProfile extends BaseModel
{
    protected $table = 'public_institution_profiles';

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'published_by' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** institution_id → institutions.id */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /** published_by → users.id */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
