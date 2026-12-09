<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Audit\Audit;
use App\Domain\Status;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * F-AUTH-04 : attribuer ou révoquer un rôle local. Pas d'auto-élévation, délégation limitée aux
 * rôles délégables du délégant (config campus.delegation), aucun rôle central créé localement.
 * La révocation fixe expires_at : le contexte qui en dépend est refusé dès la requête suivante
 * (T-AUTH-04) et l'historique est conservé.
 */
class RoleAssignmentController extends ApiController
{
    /** Rôles que l'acteur peut déléguer (F-AUTH-04 étape 1) et habilitations actives. */
    public function index(Request $request): JsonResponse
    {
        $query = $this->localQuery(RoleAssignment::class)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($request->query('membership_id'), fn ($q, $m) => $q->where('membership_id', (int) $m))
            ->with(['role', 'membership.user'])
            ->orderBy('id');

        return new JsonResponse([
            'delegable_roles' => Role::query()->whereIn('code', $this->delegable())->orderBy('label')
                ->get(['id', 'code', 'label'])->toArray(),
        ] + Paginator::cursor($query, $request, fn (RoleAssignment $a) => [
            'id' => $a->id,
            'membership_id' => $a->membership_id,
            'account' => ['first_name' => $a->membership->user->first_name, 'last_name' => $a->membership->user->last_name],
            'role' => ['code' => $a->role->code, 'label' => $a->role->label],
            'scope_data' => $a->scope_data,
            'expires_at' => $a->expires_at,
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'membership_id' => ['required', 'integer'],
            'role_id' => ['required', 'integer'],
            'scope_data' => ['nullable', 'array'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $assignment = DB::transaction(function () use ($data) {
            $role = Role::query()->find($data['role_id']);
            if ($role === null || $role->scope !== 'local' || ! in_array($role->code, $this->delegable(), true)) {
                // Rôle central, rôle d'entreprise ou délégation supérieure à celle de l'acteur.
                throw ApiException::forbidden('Vous ne pouvez pas déléguer ce rôle.', 'ROLE_NOT_DELEGABLE');
            }
            /** @var Membership $membership */
            $membership = $this->local(Membership::class, $data['membership_id'], lock: true);
            if ($membership->id === $this->membershipId()) {
                throw ApiException::forbidden('Vous ne pouvez pas modifier vos propres habilitations.', 'SELF_ELEVATION');
            }
            if ($membership->status !== Status::MEMBERSHIP_ACTIVE) {
                throw ApiException::rule('MEMBERSHIP_INACTIVE', 'Le rattachement du bénéficiaire n\'est pas actif.');
            }
            $duplicate = $this->localQuery(RoleAssignment::class)->where('membership_id', $membership->id)
                ->where('role_id', $role->id)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
            if ($duplicate) {
                throw ApiException::conflict('ROLE_ALREADY_ASSIGNED', 'Ce rôle est déjà attribué.');
            }

            $assignment = RoleAssignment::query()->create([
                'institution_id' => $this->institutionId(),
                'membership_id' => $membership->id,
                'role_id' => $role->id,
                'scope_data' => $data['scope_data'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
            ]);
            Audit::record('role.assigned', 'role_assignment', $assignment->id, [
                'membership_id' => $membership->id, 'role' => $role->code, 'expires_at' => $data['expires_at'] ?? null,
            ], $data['reason'], $this->institutionId());

            return $assignment;
        });

        return $this->created(['assignment_id' => $assignment->id, 'status' => 'active']);
    }

    public function destroy(Request $request, int $institution, string $id): Response
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($data, $id): void {
            /** @var RoleAssignment $assignment */
            $assignment = $this->local(RoleAssignment::class, $id, lock: true);
            $role = Role::query()->findOrFail($assignment->role_id);
            if (! in_array($role->code, $this->delegable(), true)) {
                throw ApiException::forbidden('Vous ne pouvez pas révoquer ce rôle.', 'ROLE_NOT_DELEGABLE');
            }
            if ($assignment->expires_at !== null && $assignment->expires_at->isPast()) {
                throw ApiException::notFound();
            }
            $assignment->expires_at = now();
            $assignment->save();
            Audit::record('role.revoked', 'role_assignment', $assignment->id, [
                'membership_id' => $assignment->membership_id, 'role' => $role->code,
            ], $data['reason'], $this->institutionId());
        });

        return $this->noContent();
    }

    /** @return list<string> */
    private function delegable(): array
    {
        return config('campus.delegation.'.$this->context()->role->code, []);
    }
}
