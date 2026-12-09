<?php

namespace App\Support\Api;

use RuntimeException;

/**
 * Erreur métier rendue au format du cahier (§11.3) :
 * {"error": {"code", "message", "fields", "request_id"}}.
 */
class ApiException extends RuntimeException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message = 'Ressource introuvable.'): self
    {
        return new self(404, 'NOT_FOUND', $message);
    }

    public static function forbidden(string $message = 'Droit insuffisant.', string $code = 'FORBIDDEN'): self
    {
        return new self(403, $code, $message);
    }

    public static function conflict(string $code, string $message, array $fields = []): self
    {
        return new self(409, $code, $message, $fields);
    }

    /** Révision obsolète : nouvelle lecture nécessaire (§11.3). */
    public static function revisionConflict(int $current): self
    {
        return new self(409, 'REVISION_CONFLICT', 'La ressource a été modifiée entre-temps. Rechargez-la.', [
            'revision' => ["Révision actuelle : {$current}."],
        ]);
    }

    /** Règle métier non satisfaite (422). */
    public static function rule(string $code, string $message, array $fields = []): self
    {
        return new self(422, $code, $message, $fields);
    }
}
