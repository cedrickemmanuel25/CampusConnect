<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table official_documents [L] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class OfficialDocument extends BaseModel
{
    use BelongsToInstitution;

    protected $table = 'official_documents';

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revision' => 'integer',
        ];
    }

    /** enrollment_id → enrollments.id */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    /** template_id → document_templates.id */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }

    /** service_request_id → service_requests.id */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }

    /** issuer_id → institution_users.id */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'issuer_id');
    }

    /** replaces_id → official_documents.id */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(OfficialDocument::class, 'replaces_id');
    }

    /** file_id → files.id */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
