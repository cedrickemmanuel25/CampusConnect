<?php

namespace App\Domain\Access;

use App\Domain\Audit\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouverture d'une session après une authentification réussie (F-AUTH-02, §11.2) : session HTTP-only
 * pour le Web de première partie, jeton révocable pour l'application native. Partagée par la connexion
 * et par l'activation d'un compte (lien de confirmation ou d'invitation, KNOWN_ISSUES §G1).
 */
final class SessionOpener
{
    public function __construct(private readonly ContextService $contexts) {}

    /** @return array<string, mixed> charge utile de connexion (compte, canal, contextes, contexte actif). */
    public function open(Request $request, User $user, ?string $deviceName, string $auditAction = 'auth.login'): array
    {
        $channel = Channel::forLogin($request);
        $payload = [];
        if ($channel === Channel::Web) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        } else {
            $token = $user->createToken($deviceName ?? 'application mobile');
            $user->withAccessToken($token->accessToken);
            $payload['token'] = $token->plainTextToken;
            $payload['token_type'] = 'Bearer';
        }
        $request->setUserResolver(fn () => $user);

        $available = $this->contexts->available($user, $channel);
        $active = null;
        if ($available->count() === 1) {
            // Un seul espace accessible : ouverture directe après contrôle (F-AUTH-02 étape 3).
            $active = $this->contexts->select($request, $available->first()->id);
        }

        Audit::record($auditAction, 'user', $user->id, ['channel' => $channel->value], actorId: $user->id);

        return $payload + [
            'account' => self::account($user),
            'channel' => $channel->value,
            'contexts' => $available->map(fn (ActiveContext $c) => $c->toArray(false))->all(),
            'web_only_count' => $this->contexts->webOnlyCount($user, $channel),
            'active_context' => $active?->toArray(),
            'context_revision' => $active?->revision,
        ];
    }

    /** @return array<string, mixed> */
    public static function account(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email_verified' => $user->email_verified_at !== null,
            'status' => $user->status,
        ];
    }
}
