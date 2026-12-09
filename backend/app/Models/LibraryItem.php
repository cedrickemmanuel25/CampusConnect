<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table library_items [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class LibraryItem extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'library_items';

    protected function casts(): array
    {
        return [
            'access_rule' => 'array',
        ];
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
