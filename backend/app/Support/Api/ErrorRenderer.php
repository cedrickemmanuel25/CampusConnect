<?php

namespace App\Support\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Transforme toute erreur de l'API au format unique du cahier (§11.3). Aucun détail interne
 * (trace, SQL) n'est exposé hors mode debug.
 */
final class ErrorRenderer
{
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $code, $message, $fields, $headers] = match (true) {
            $e instanceof ApiException => [$e->status, $e->errorCode, $e->getMessage(), $e->fields, $e->headers],
            $e instanceof ValidationException => [422, 'VALIDATION_FAILED', 'Certains champs sont invalides.', $e->errors(), []],
            $e instanceof AuthenticationException => [401, 'UNAUTHENTICATED', 'Session absente ou expirée.', [], []],
            $e instanceof AuthorizationException => [403, 'FORBIDDEN', 'Droit insuffisant.', [], []],
            $e instanceof ModelNotFoundException => [404, 'NOT_FOUND', 'Ressource introuvable.', [], []],
            $e instanceof TokenMismatchException => [419, 'CSRF_TOKEN_MISMATCH', 'Jeton CSRF invalide ou expiré.', [], []],
            $e instanceof ThrottleRequestsException => [429, 'RATE_LIMITED', 'Trop de requêtes. Réessayez plus tard.', [], $e->getHeaders()],
            // ACC-15 : mode maintenance (`php artisan down`) distingué d'une panne (« Maintenance en cours »).
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === 503 && app()->maintenanceMode()->active() => [
                503,
                'MAINTENANCE',
                'Maintenance en cours. Réessayez après son rétablissement.',
                [],
                $e->getHeaders(),
            ],
            $e instanceof HttpExceptionInterface => [
                $e->getStatusCode(),
                self::codeFor($e->getStatusCode()),
                self::messageFor($e->getStatusCode()),
                [],
                $e->getHeaders(),
            ],
            default => [500, 'SERVER_ERROR', 'Erreur interne. Réessayez plus tard.', [], []],
        };

        $payload = ['error' => [
            'code' => $code,
            'message' => $message,
            'fields' => (object) $fields,
            'request_id' => RequestId::current($request),
        ]];
        if ($status === 500 && config('app.debug')) {
            $payload['error']['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
        }

        return new JsonResponse($payload, $status, $headers + ['X-Request-Id' => RequestId::current($request)]);
    }

    private static function codeFor(int $status): string
    {
        return match ($status) {
            401 => 'UNAUTHENTICATED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'CONFLICT',
            413 => 'PAYLOAD_TOO_LARGE',
            419 => 'CSRF_TOKEN_MISMATCH',
            422 => 'UNPROCESSABLE',
            429 => 'RATE_LIMITED',
            503 => 'SERVICE_UNAVAILABLE',
            default => 'HTTP_'.$status,
        };
    }

    private static function messageFor(int $status): string
    {
        return match ($status) {
            404 => 'Ressource introuvable.',
            405 => 'Méthode non autorisée.',
            503 => 'Service temporairement indisponible.',
            default => 'La requête ne peut pas aboutir.',
        };
    }
}
