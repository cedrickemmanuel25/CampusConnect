<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\SessionOpener;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Notifications\AccountActivationLink;
use App\Notifications\AccountAlreadyExists;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * F-AUTH-01 étape 1 « Saisir les coordonnées et confirmer l'adresse e-mail » pour une personne sans
 * compte (option C du porteur, 2026-12-08, KNOWN_ISSUES §G1). Routes hors catalogue §12.
 *
 * 1. POST /auth/register : nom, prénom, adresse. Réponse neutre (l'existence d'un compte n'est jamais
 *    révélée). Compte créé sans mot de passe utilisable, adresse non confirmée, aucun droit.
 * 2. Le lien reçu ouvre ACC-05 ; POST /auth/activate confirme l'adresse, enregistre le mot de passe et
 *    ouvre la session. Le jeton intègre l'empreinte du secret courant : il ne sert qu'une fois.
 */
class RegistrationController extends ApiController
{
    private const TTL_SECONDS = 86400;

    public function __construct(private readonly SessionOpener $sessions) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:191'],
        ]);
        $email = mb_strtolower($data['email']);
        $names = ['first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name'])];

        $user = DB::transaction(function () use ($email, $names) {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user === null) {
                // Secret aléatoire jamais communiqué : aucune connexion possible avant l'activation.
                $user = User::query()->create($names + [
                    'email' => $email, 'password_hash' => Str::random(64), 'status' => User::STATUS_ACTIVE,
                ]);
                Audit::record('auth.account.registered', 'user', $user->id, actorId: $user->id);
            } elseif ($user->isActive() && $user->email_verified_at === null) {
                // Compte pas encore activé : la dernière saisie corrige le nom, un nouveau lien est envoyé.
                $user->fill($names)->save();
            }

            return $user;
        });

        if ($user->isActive()) {
            $user->notify($user->email_verified_at === null
                ? new AccountActivationLink(self::tokenFor($user, time() + self::TTL_SECONDS))
                : new AccountAlreadyExists);
        }

        // Réponse neutre, que le compte existe ou non.
        return $this->accepted(['status' => 'accepted']);
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers(), 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $parts = explode('.', $data['token']);
            $user = count($parts) === 3 && ctype_digit($parts[0]) && ctype_digit($parts[1])
                ? User::query()->lockForUpdate()->find((int) $parts[0]) : null;
            if ($user === null || ! $user->isActive() || $user->email_verified_at !== null || (int) $parts[1] < time()
                || ! hash_equals(self::tokenFor($user, (int) $parts[1]), $data['token'])) {
                throw ApiException::rule('ACTIVATION_TOKEN_INVALID', 'Ce lien d\'activation est invalide, expiré ou déjà utilisé.');
            }

            $user->forceFill(['password_hash' => $data['password'], 'email_verified_at' => now()])->save();
            // Toute session antérieure est révoquée : seul le titulaire de la boîte aux lettres reste connecté.
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            Audit::record('auth.account.activated', 'user', $user->id, actorId: $user->id);

            return $user;
        });

        return new JsonResponse($this->sessions->open($request, $user, $data['device_name'] ?? null));
    }

    /** Jeton signé lié au compte, à l'adresse et au secret courant (usage unique), valable 24 h. */
    public static function tokenFor(User $user, int $expires): string
    {
        $secret = hash('sha256', (string) $user->getRawOriginal('password_hash'));
        $mac = hash_hmac('sha256', "activate|{$user->id}|{$user->email}|{$expires}|{$secret}", (string) config('app.key'));

        return "{$user->id}.{$expires}.{$mac}";
    }
}
