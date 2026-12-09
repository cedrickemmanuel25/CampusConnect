<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table request_attachments [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class RequestAttachment extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'request_attachments';

    protected function casts(): array
    {
        return [
        ];
    }

    /** request_id → service_requests.id */
    public function requestRecord(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
