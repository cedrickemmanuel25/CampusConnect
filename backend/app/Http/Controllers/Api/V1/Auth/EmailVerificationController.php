<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Notifications\VerifyEmailLink;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Confirmation de l'adresse e-mail (F-AUTH-01 étape 1 : « confirmer l'adresse e-mail »).
 * Jeton signé (HMAC avec la clé applicative), lié au compte et à l'adresse, valable 24 h.
 */
class EmailVerificationController extends ApiController
{
    private const TTL_SECONDS = 86400;

    public function send(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->email_verified_at === null) {
            $user->notify(new VerifyEmailLink(self::tokenFor($user, time() + self::TTL_SECONDS)));
        }

        return $this->accepted(['status' => 'accepted']);
    }

    public function verify(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        $parts = explode('.', $data['token']);
        $user = count($parts) === 3 && ctype_digit($parts[0]) && ctype_digit($parts[1])
            ? User::query()->find((int) $parts[0]) : null;
        if ($user === null || (int) $parts[1] < time() || ! hash_equals(self::tokenFor($user, (int) $parts[1]), $data['token'])) {
            throw ApiException::rule('VERIFICATION_TOKEN_INVALID', 'Ce lien de confirmation est invalide ou expiré.');
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            Audit::record('auth.email.verified', 'user', $user->id, actorId: $user->id);
        }

        return $this->noContent();
    }

    public static function tokenFor(User $user, int $expires): string
    {
        $mac = hash_hmac('sha256', "verify|{$user->id}|{$user->email}|{$expires}", (string) config('app.key'));

        return "{$user->id}.{$expires}.{$mac}";
    }
}
