<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table document_templates [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class DocumentTemplate extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'document_templates';

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'validity_policy' => 'array',
            'revision' => 'integer',
            'approved_by' => 'integer',
        ];
    }

    /** approved_by → institution_users.id */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'approved_by');
    }

    /** template_file_id → files.id */
    public function templateFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'template_file_id');
    }
}
