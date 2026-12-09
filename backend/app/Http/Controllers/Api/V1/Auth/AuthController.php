<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\ActiveContext;
use App\Domain\Access\Channel;
use App\Domain\Access\ContextService;
use App\Domain\Access\SessionOpener;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\DeviceToken;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * F-AUTH-02 (connexion, contextes), F-AUTH-05 (déconnexion, sessions et appareils).
 *
 * Le canal provient du mécanisme d'authentification (§11.5) : une requête Web de première partie
 * (session Sanctum) reçoit une session HTTP-only, jamais un jeton ; l'application native reçoit un
 * jeton révocable. MFA (D02) : décision ouverte, aucun second facteur n'est encore exigé.
 */
class AuthController extends ApiController
{
    public function __construct(private readonly ContextService $contexts, private readonly SessionOpener $sessions) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
            'code_mfa' => ['nullable', 'string', 'max:16'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        // Erreur générique : ne révèle ni l'existence du compte ni la cause (F-AUTH-02).
        if ($user === null || ! Hash::check($data['password'], $user->password_hash)) {
            throw ApiException::rule('INVALID_CREDENTIALS', 'Identifiants invalides.');
        }
        if (! $user->isActive()) {
            throw ApiException::forbidden('Ce compte est suspendu.', 'ACCOUNT_SUSPENDED');
        }

        return new JsonResponse($this->sessions->open($request, $user, $data['device_name'] ?? null));
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        Audit::record('auth.logout', 'user', $user->id, actorId: $user->id);

        return $this->noContent();
    }

    public function contexts(Request $request): JsonResponse
    {
        $user = $request->user();
        $channel = Channel::of($request);
        $active = $this->contexts->resolve($request);

        return new JsonResponse([
            'contexts' => $this->contexts->available($user, $channel)->map(fn (ActiveContext $c) => $c->toArray(false))->all(),
            'web_only_count' => $this->contexts->webOnlyCount($user, $channel),
            'active_context_id' => $active?->id,
        ]);
    }

    public function selectContext(Request $request): JsonResponse
    {
        $data = $request->validate(['context_id' => ['required', 'string', 'max:64']]);
        $context = $this->contexts->select($request, $data['context_id']);
        Audit::record('auth.context.selected', 'user', $request->user()->id, [
            'scope' => $context->scope, 'role' => $context->role->code, 'institution_id' => $context->institutionId,
        ], institutionId: $context->institutionId);

        return new JsonResponse([
            'active_context' => $context->toArray(),
            'context_revision' => $context->revision,
            'capabilities' => $context->permissions,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $context = $this->contexts->resolve($request);

        return new JsonResponse([
            'account' => SessionOpener::account($request->user()),
            'channel' => Channel::of($request)->value,
            'context' => $context?->toArray(),
            'context_revision' => $context?->revision,
            'capabilities' => $context?->permissions ?? [],
        ]);
    }

    /** Sessions Web et appareils natifs du titulaire (F-AUTH-05). */
    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $currentSession = $request->hasSession() ? $request->session()->getId() : null;

        $tokens = $user->tokens()->orderByDesc('last_used_at')->get()->map(fn (PersonalAccessToken $t) => [
            'id' => 'tok_'.$t->id,
            'kind' => 'native',
            'label' => $t->name,
            'last_activity_at' => ($t->last_used_at ?? $t->created_at)?->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'created_at' => $t->created_at?->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'current' => $current instanceof PersonalAccessToken && $current->id === $t->id,
        ]);

        $web = collect();
        if (config('session.driver') === 'database') {
            $web = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->orderByDesc('last_activity')->get()
                ->map(fn ($s) => [
                    'id' => 'web_'.hash_hmac('sha256', $s->id, (string) config('app.key')),
                    'kind' => 'web',
                    'label' => mb_substr((string) $s->user_agent, 0, 120),
                    'last_activity_at' => gmdate('Y-m-d\TH:i:s.000\Z', (int) $s->last_activity),
                    'created_at' => null,
                    'current' => $currentSession !== null && hash_equals($s->id, $currentSession),
                ]);
        }

        return new JsonResponse(['sessions' => $tokens->concat($web)->values()->all()]);
    }

    public function revokeSession(Request $request, string $id): Response
    {
        $user = $request->user();
        if (str_starts_with($id, 'tok_') && ctype_digit(substr($id, 4))) {
            $deleted = $user->tokens()->whereKey((int) substr($id, 4))->delete();
        } elseif (str_starts_with($id, 'web_') && config('session.driver') === 'database') {
            $table = config('session.table', 'sessions');
            $match = DB::table($table)->where('user_id', $user->id)->pluck('id')
                ->first(fn ($sid) => hash_equals('web_'.hash_hmac('sha256', $sid, (string) config('app.key')), $id));
            $deleted = $match !== null ? DB::table($table)->where('id', $match)->delete() : 0;
        } else {
            $deleted = 0;
        }
        if ($deleted === 0) {
            throw ApiException::notFound();
        }
        Audit::record('auth.session.revoked', 'user', $user->id, ['session' => substr($id, 0, 4)], actorId: $user->id);

        return $this->noContent();
    }

    /** Enregistre ou renouvelle le jeton push de l'appareil courant (notifications, §9.17). */
    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:android,ios,web'],
        ]);
        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'], 'revoked_at' => null],
        );

        return $this->created(['device_id' => $device->id]);
    }

    public function revokeDevice(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        DeviceToken::query()->where('user_id', $request->user()->id)->where('token', $data['token'])
            ->update(['revoked_at' => now()]);

        return $this->noContent();
    }
}
