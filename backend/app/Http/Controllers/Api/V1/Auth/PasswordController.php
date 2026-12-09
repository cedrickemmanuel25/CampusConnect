<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Notifications\PasswordResetLink;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * F-AUTH-03 : récupération sans divulguer l'existence du compte, jeton à usage unique et limité
 * dans le temps (conservé haché), révocation de toutes les sessions après changement.
 */
class PasswordController extends ApiController
{
    private const TTL_MINUTES = 60;

    public function requestReset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:191']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user !== null && $user->isActive()) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => hash('sha256', $token), 'created_at' => now()],
            );
            $user->notify(new PasswordResetLink($token, self::TTL_MINUTES));
            Audit::record('auth.password.reset_requested', 'user', $user->id, actorId: $user->id);
        }

        // Réponse neutre, que le compte existe ou non.
        return $this->accepted(['status' => 'accepted']);
    }

    public function reset(Request $request): Response
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers(), 'max:255'],
        ]);

        DB::transaction(function () use ($data): void {
            $row = DB::table('password_reset_tokens')->where('token', hash('sha256', $data['token']))->lockForUpdate()->first();
            $user = $row !== null ? User::query()->where('email', $row->email)->lockForUpdate()->first() : null;
            $expired = $row === null || Carbon::parse($row->created_at)->addMinutes(self::TTL_MINUTES)->isPast();
            if ($expired || $user === null || ! $user->isActive()) {
                throw ApiException::rule('RESET_TOKEN_INVALID', 'Ce lien de réinitialisation est invalide ou expiré.');
            }

            // Usage unique : le jeton est supprimé dans la même transaction.
            DB::table('password_reset_tokens')->where('email', $row->email)->delete();
            $user->forceFill(['password_hash' => $data['password']])->save();

            // Révocation des sessions précédentes (jetons natifs et sessions Web).
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            DB::table('device_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);

            Audit::record('auth.password.reset', 'user', $user->id, actorId: $user->id);
            DB::afterCommit(fn () => $user->notify(new PasswordChanged));
        });

        return $this->noContent();
    }
}
