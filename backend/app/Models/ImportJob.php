<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table import_jobs [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ImportJob extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'import_jobs';

    protected function casts(): array
    {
        return [
            'summary' => 'array',
        ];
    }

    /** actor_id → institution_users.id */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'actor_id');
    }

    /** source_file_id → files.id */
    public function sourceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'source_file_id');
    }
}
