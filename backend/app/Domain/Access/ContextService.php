<?php

namespace App\Domain\Access;

use App\Domain\Status;
use App\Models\CentralAssignment;
use App\Models\CompanyUser;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Résolution des espaces accessibles et du contexte actif (F-AUTH-02, §11.5, RG-01, RG-17 à RG-19).
 *
 * Le contexte est revalidé à chaque requête : compte actif, rattachement actif, institution active,
 * habilitation non expirée, entreprise vérifiée. Une habilitation révoquée invalide immédiatement
 * le contexte (T-AUTH-04), sans attendre une nouvelle connexion.
 */
class ContextService
{
    private const SESSION_ID = 'cc_context_id';

    private const SESSION_REVISION = 'cc_context_revision';

    /** @var array<int, list<string>> */
    private array $permissionCache = [];

    /** @return Collection<int, ActiveContext> */
    public function available(User $user, Channel $channel): Collection
    {
        return $this->allContexts($user, $channel)->filter(fn (ActiveContext $c) => $this->allowedOnChannel($c->role, $channel))->values();
    }

    /** Nombre d'espaces réservés au Web, signalés au client natif sans aucune donnée (ACC-14). */
    public function webOnlyCount(User $user, Channel $channel): int
    {
        if ($channel === Channel::Web) {
            return 0;
        }

        return $this->allContexts($user, $channel)->reject(fn (ActiveContext $c) => $this->allowedOnChannel($c->role, $channel))->count();
    }

    public function select(Request $request, string $contextId): ActiveContext
    {
        $user = $request->user();
        $channel = Channel::of($request);
        $context = $this->available($user, $channel)->first(fn (ActiveContext $c) => hash_equals($c->id, $contextId));
        if ($context === null) {
            // Contexte inexistant ou non autorisé : aucune divulgation de son existence.
            throw new ApiException(403, 'CONTEXT_FORBIDDEN', 'Cet espace n\'est pas accessible.');
        }

        $revision = $this->store($request, $context->id);

        return $context->withRevision($revision);
    }

    /**
     * Contexte actif revalidé, ou null si aucun contexte n'est sélectionné ou s'il a été retiré.
     * $suspended précise le motif du retrait (ACC-14 « Espace indisponible ») : rattachement ou
     * établissement suspendu, sans aucune autre information sur l'espace.
     */
    public function resolve(Request $request, ?bool &$revoked = null, ?bool &$suspended = null): ?ActiveContext
    {
        $revoked = false;
        $suspended = false;
        [$id, $revision] = $this->stored($request);
        if ($id === null) {
            return null;
        }
        $context = $this->available($request->user(), Channel::of($request))->first(fn (ActiveContext $c) => hash_equals($c->id, $id));
        if ($context === null) {
            $revoked = true;
            $suspended = $this->wasSuspended($request->user(), $id);
            $this->clear($request);

            return null;
        }

        return $context->withRevision($revision);
    }

    public function clear(Request $request): void
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->forceFill(['context_id' => null])->save();
        } elseif ($request->hasSession()) {
            $request->session()->forget([self::SESSION_ID]);
        }
    }

    /** @return list<string> permissions du rôle pour le canal (les permissions « web » sont retirées du natif) */
    public function permissionsFor(Role $role, Channel $channel): array
    {
        $all = $this->permissionCache[$role->id] ??= DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $role->id)
            ->orderBy('permissions.code')
            ->pluck('permissions.code')
            ->all();
        if ($channel === Channel::Web) {
            return $all;
        }
        $catalog = config('campus.permissions');

        return array_values(array_filter($all, fn (string $code) => ($catalog[$code][1] ?? 'web') === 'any'));
    }

    private function allowedOnChannel(Role $role, Channel $channel): bool
    {
        return $channel === Channel::Web || (bool) (config("campus.roles.{$role->code}.mobile") ?? false);
    }

    /** @return Collection<int, ActiveContext> */
    private function allContexts(User $user, Channel $channel): Collection
    {
        if (! $user->isActive()) {
            return collect();
        }
        $now = now();
        $contexts = collect();

        // Contextes locaux : rattachement actif + institution active + rôle local non expiré.
        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('status', Status::MEMBERSHIP_ACTIVE)
            ->whereHas('institution', fn ($q) => $q->where('status', Status::INSTITUTION_ACTIVE))
            ->with('institution')
            ->get();
        foreach ($memberships as $membership) {
            $assignments = RoleAssignment::query()
                ->where('institution_id', $membership->institution_id)
                ->where('membership_id', $membership->id)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->with('role')
                ->get();
            foreach ($assignments as $assignment) {
                if ($assignment->role?->scope !== 'local') {
                    continue;
                }
                $contexts->push(new ActiveContext(
                    id: $this->opaqueId("local:{$membership->id}:{$assignment->id}"),
                    scope: 'local',
                    role: $assignment->role,
                    channel: $channel,
                    permissions: $this->permissionsFor($assignment->role, $channel),
                    label: $membership->institution->name.' — '.$assignment->role->label,
                    institutionId: $membership->institution_id,
                    membershipId: $membership->id,
                    roleAssignmentId: $assignment->id,
                ));
            }
        }

        // Contextes centraux : habilitation centrale non expirée.
        $central = CentralAssignment::query()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->with('role')
            ->get();
        foreach ($central as $assignment) {
            if ($assignment->role?->scope !== 'central') {
                continue;
            }
            $contexts->push(new ActiveContext(
                id: $this->opaqueId("central:{$assignment->id}"),
                scope: 'central',
                role: $assignment->role,
                channel: $channel,
                permissions: $this->permissionsFor($assignment->role, $channel),
                label: 'CAMPUS CONNECT — '.$assignment->role->label,
                centralAssignmentId: $assignment->id,
            ));
        }

        // Contextes entreprise : adhésion active à une entreprise vérifiée.
        $recruiter = Role::query()->where('code', 'recruiter')->first();
        if ($recruiter !== null) {
            $companyUsers = CompanyUser::query()
                ->where('user_id', $user->id)
                ->where('status', Status::COMPANY_USER_ACTIVE)
                ->whereHas('company', fn ($q) => $q->where('status', Status::COMPANY_VERIFIED))
                ->with('company')
                ->get();
            foreach ($companyUsers as $companyUser) {
                $contexts->push(new ActiveContext(
                    id: $this->opaqueId("company:{$companyUser->id}"),
                    scope: 'company',
                    role: $recruiter,
                    channel: $channel,
                    permissions: $this->permissionsFor($recruiter, $channel),
                    label: $companyUser->company->name.' — '.$recruiter->label,
                    companyId: $companyUser->company_id,
                ));
            }
        }

        return $contexts;
    }

    /** Le contexte retiré appartenait-il à un rattachement ou à un établissement suspendu ? */
    private function wasSuspended(User $user, string $id): bool
    {
        $memberships = Membership::query()->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('status', Status::MEMBERSHIP_SUSPENDED)
                ->orWhereHas('institution', fn ($i) => $i->where('status', Status::INSTITUTION_SUSPENDED)))
            ->get(['id', 'institution_id']);
        foreach ($memberships as $membership) {
            $assignments = RoleAssignment::query()->where('institution_id', $membership->institution_id)
                ->where('membership_id', $membership->id)->pluck('id');
            foreach ($assignments as $assignmentId) {
                if (hash_equals($this->opaqueId("local:{$membership->id}:{$assignmentId}"), $id)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function opaqueId(string $key): string
    {
        return 'ctx_'.substr(hash_hmac('sha256', $key, (string) config('app.key')), 0, 40);
    }

    /** @return array{0: ?string, 1: int} */
    private function stored(Request $request): array
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            return [$token->context_id, (int) $token->context_revision];
        }
        if ($request->hasSession()) {
            return [$request->session()->get(self::SESSION_ID), (int) $request->session()->get(self::SESSION_REVISION, 0)];
        }

        return [null, 0];
    }

    /** Enregistre le nouveau contexte et incrémente la révision de façon atomique. */
    private function store(Request $request, string $contextId): int
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            DB::table('personal_access_tokens')->where('id', $token->id)->update([
                'context_id' => $contextId,
                'context_revision' => DB::raw('context_revision + 1'),
            ]);

            return (int) DB::table('personal_access_tokens')->where('id', $token->id)->value('context_revision');
        }
        $revision = (int) $request->session()->get(self::SESSION_REVISION, 0) + 1;
        $request->session()->put([self::SESSION_ID => $contextId, self::SESSION_REVISION => $revision]);

        return $revision;
    }
}
