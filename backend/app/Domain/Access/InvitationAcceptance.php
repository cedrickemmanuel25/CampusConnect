<?php

namespace App\Domain\Access;

use App\Domain\Audit\Audit;
use App\Domain\Status;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Teacher;
use App\Models\User;
use App\Support\Api\ApiException;

/**
 * Invitation nominative (F-ENS-01) : recherche d'une invitation valable et acceptation, qui active le
 * rattachement et le rôle accordé. Utilisée par un compte connecté (POST /auth/membership-requests) et par
 * l'activation d'un compte créé depuis le lien d'invitation (POST /auth/invitations/activate).
 */
final class InvitationAcceptance
{
    /** Invitation non utilisée et non expirée de l'établissement, ou null. */
    public static function find(int $institutionId, string $token, bool $lock = false): ?Invitation
    {
        $query = Invitation::query()->where('institution_id', $institutionId)->where('token_hash', hash('sha256', $token));
        $invitation = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($invitation === null || $invitation->used_at !== null || $invitation->expires_at->isPast()) {
            return null;
        }

        return $invitation;
    }

    public static function invalid(): ApiException
    {
        return ApiException::rule('INVITATION_INVALID', 'Invitation invalide, utilisée ou expirée : demandez une nouvelle invitation.');
    }

    /** À appeler dans une transaction, invitation verrouillée. */
    public static function accept(Invitation $invitation, User $user, Institution $institution, ?Membership $membership): Membership
    {
        if (mb_strtolower($invitation->email) !== $user->email) {
            throw self::invalid();
        }

        $membership ??= new Membership(['institution_id' => $institution->id, 'user_id' => $user->id]);
        $membership->status = Status::MEMBERSHIP_ACTIVE;
        $membership->save();

        $role = Role::query()->findOrFail($invitation->role_id);
        self::grantRole($membership, $role->code);
        if ($role->code === 'teacher') {
            $teacher = Teacher::query()->firstOrNew(['institution_id' => $institution->id, 'membership_id' => $membership->id]);
            if (! $teacher->exists) {
                // Invité sans compte au moment de l'invitation : le profil n'a pas pu être préparé, les
                // champs saisis par l'établissement sont repris du journal de l'invitation.
                $details = AuditLog::query()->where('action', 'teacher.invited')->where('object_type', 'invitation')
                    ->where('object_id', $invitation->id)->value('details') ?? [];
                $teacher->professional_code = $details['professional_code'] ?? null;
                $teacher->speciality = $details['speciality'] ?? null;
            }
            $teacher->status = 'active';
            $teacher->save();
        }
        $invitation->used_at = now();
        $invitation->save();

        Audit::record('invitation.accepted', 'invitation', $invitation->id, ['role' => $role->code], institutionId: $institution->id, actorId: $user->id);

        return $membership;
    }

    public static function grantRole(Membership $membership, string $roleCode): void
    {
        $role = Role::query()->where('code', $roleCode)->firstOrFail();
        $exists = RoleAssignment::query()->where('institution_id', $membership->institution_id)
            ->where('membership_id', $membership->id)->where('role_id', $role->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
        if (! $exists) {
            RoleAssignment::query()->create([
                'institution_id' => $membership->institution_id,
                'membership_id' => $membership->id,
                'role_id' => $role->id,
            ]);
        }
    }
}
