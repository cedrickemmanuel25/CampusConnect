<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Support\Api\RequestId;

/**
 * Journal des actions sensibles, en ajout seul (RG-16, §13.5 audit_logs). Ne jamais y écrire de
 * secret, de mot de passe, de message privé ni d'adresse en clair (RG-19 frontière publique).
 */
final class Audit
{
    public static function record(
        string $action,
        string $objectType,
        ?int $objectId = null,
        array $details = [],
        ?string $reason = null,
        ?int $institutionId = null,
        ?int $actorId = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'institution_id' => $institutionId,
            'actor_id' => $actorId ?? auth()->id(),
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'reason' => $reason,
            'details' => $details,
            'request_id' => RequestId::current(),
        ]);
    }
}
