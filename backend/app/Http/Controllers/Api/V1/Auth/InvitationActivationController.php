<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\InvitationAcceptance;
use App\Domain\Access\SessionOpener;
use App\Domain\Audit\Audit;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * F-ENS-01 étape 1 « Créer ou retrouver le compte » depuis le lien d'invitation nominatif, pour une
 * personne qui n'a pas encore de compte (option C du porteur, 2026-12-08, KNOWN_ISSUES §G1).
 * Routes hors catalogue §12. La possession du lien prouve la maîtrise de l'adresse : le compte est
 * créé avec l'adresse confirmée, l'invitation acceptée et la session ouverte en une seule opération.
 * Une personne qui a déjà un compte se connecte, puis accepte l'invitation (POST /auth/membership-requests).
 */
class InvitationActivationController extends ApiController
{
    public function __construct(private readonly SessionOpener $sessions) {}

    /** Ce que le lien permet d'afficher avant de continuer : établissement, adresse invitée, compte existant ou non. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validateLink($request);
        $invitation = InvitationAcceptance::find((int) $data['institution_id'], $data['token']) ?? throw InvitationAcceptance::invalid();
        $institution = $this->institution($invitation->institution_id);

        return new JsonResponse([
            'institution' => ['id' => $institution->id, 'name' => $institution->name],
            'email' => $invitation->email,
            'role' => Role::query()->whereKey($invitation->role_id)->value('code'),
            'account_exists' => User::query()->where('email', mb_strtolower($invitation->email))->exists(),
            'expires_at' => $invitation->expires_at->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ]);
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $this->validateLink($request, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers(), 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $invitation = InvitationAcceptance::find((int) $data['institution_id'], $data['token'], lock: true)
                ?? throw InvitationAcceptance::invalid();
            $institution = $this->institution($invitation->institution_id);
            $email = mb_strtolower($invitation->email);
            if (User::query()->where('email', $email)->lockForUpdate()->exists()) {
                throw ApiException::conflict('ACCOUNT_EXISTS', 'Un compte existe déjà pour cette adresse : connectez-vous pour accepter l\'invitation.');
            }

            $user = User::query()->create([
                'email' => $email, 'password_hash' => $data['password'],
                'first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']),
                'status' => User::STATUS_ACTIVE, 'email_verified_at' => now(),
            ]);
            Audit::record('auth.account.activated', 'user', $user->id, ['via' => 'invitation'], actorId: $user->id);
            InvitationAcceptance::accept($invitation, $user, $institution, null);

            return $user;
        });

        return new JsonResponse($this->sessions->open($request, $user, $data['device_name'] ?? null));
    }

    /** @param array<string, mixed> $extra */
    private function validateLink(Request $request, array $extra = []): array
    {
        return $request->validate([
            'institution_id' => ['required', 'integer'],
            'token' => ['required', 'string', 'max:128'],
        ] + $extra);
    }

    private function institution(int $id): Institution
    {
        return Institution::query()->whereKey($id)->where('status', Status::INSTITUTION_ACTIVE)->first()
            ?? throw ApiException::rule('INSTITUTION_UNAVAILABLE', 'Cet établissement n\'accepte pas de rattachement.');
    }
}
