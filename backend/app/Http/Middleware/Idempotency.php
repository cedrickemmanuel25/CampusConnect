<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Clé Idempotency-Key liée à l'acteur, à la route et au contenu (§11.3, idempotency_keys) :
 * même clé + même contenu → la réponse initiale est rejouée ; même clé + contenu différent → 409.
 * Sans en-tête, la requête est traitée normalement.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get('Idempotency-Key');
        $user = $request->user();
        if ($key === null || $user === null) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $key)) {
            throw ApiException::rule('IDEMPOTENCY_KEY_INVALID', 'Clé d\'idempotence invalide.');
        }

        $routeKey = $request->method().' '.$request->route()?->uri().' '.json_encode($request->route()?->originalParameters());
        $hash = hash('sha256', $request->getContent());

        $existing = IdempotencyKey::query()
            ->where('user_id', $user->id)->where('route_key', $routeKey)->where('client_key', $key)
            ->where('expires_at', '>', now())
            ->first();
        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $hash)) {
                throw ApiException::conflict('IDEMPOTENCY_KEY_REUSED', 'Cette clé a déjà été utilisée pour une autre requête.');
            }

            return new JsonResponse($existing->response_data['body'], $existing->response_data['status'], ['Idempotent-Replayed' => 'true']);
        }

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            try {
                IdempotencyKey::query()->where('user_id', $user->id)->where('route_key', $routeKey)
                    ->where('client_key', $key)->where('expires_at', '<=', now())->delete();
                IdempotencyKey::query()->create([
                    'user_id' => $user->id,
                    'route_key' => mb_substr($routeKey, 0, 191),
                    'client_key' => $key,
                    'request_hash' => $hash,
                    'response_data' => ['status' => $response->getStatusCode(), 'body' => $response->getData(true)],
                    'expires_at' => now()->addHours((int) config('campus.idempotency_ttl_hours', 24)),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Requête concurrente avec la même clé : la première réponse enregistrée fait foi.
            }
        }

        return $response;
    }
}
