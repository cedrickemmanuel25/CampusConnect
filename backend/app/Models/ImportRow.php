<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table import_rows [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class ImportRow extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'import_rows';

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'errors' => 'array',
        ];
    }

    /** job_id → import_jobs.id */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'job_id');
    }
}
