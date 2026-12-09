<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\CentralAssignment;
use App\Models\CentralRoleApproval;
use App\Models\Role;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CEN-07 — délégation des privilèges centraux : demande motivée → approbation distincte →
 * attribution pour une durée → révocation immédiate. Aucun agent ne s'octroie son propre privilège ;
 * le contexte actif étant recalculé à chaque requête, une révocation retire aussitôt les capacités.
 */
class CentralRoleController extends Controller
{
    public function approvals(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'used'])]]);
        $query = CentralRoleApproval::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (CentralRoleApproval $a) => [
            'approval_ref' => $a->id, 'user_id' => $a->user_id, 'role' => Role::query()->whereKey($a->role_id)->value('code'),
            'requested_by' => $a->requested_by, 'approved_by' => $a->approved_by, 'justification' => $a->justification,
            'status' => $a->status, 'expires_at' => $a->expires_at, 'created_at' => $a->created_at,
        ]));
    }

    public function requestApproval(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'role_id' => ['required', 'integer'],
            'justification' => ['required', 'string', 'min:10', 'max:2000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $this->assertGrantable($data['user_id'], $data['role_id'], $request);
        $approval = CentralRoleApproval::query()->create($data + ['requested_by' => $request->user()->id, 'status' => 'pending']);
        Audit::record('central_role.requested', 'central_role_approval', $approval->id, ['user_id' => $data['user_id'], 'role_id' => $data['role_id']]);

        return new JsonResponse(['approval_ref' => $approval->id, 'status' => $approval->status], 201);
    }

    public function decide(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $approval = DB::transaction(function () use ($data, $id, $request) {
            $approval = CentralRoleApproval::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            $me = $request->user()->id;
            if ($approval->requested_by === $me || $approval->user_id === $me) {
                throw ApiException::forbidden('L’approbation doit venir d’une personne distincte.', 'DISTINCT_APPROVER_REQUIRED');
            }
            if ($approval->status !== 'pending') {
                throw ApiException::conflict('ALREADY_DECIDED', 'Cette demande a déjà été traitée.');
            }
            $approval->status = $data['decision'] === 'approve' ? 'approved' : 'rejected';
            $approval->approved_by = $me;
            $approval->save();
            Audit::record("central_role.{$approval->status}", 'central_role_approval', $approval->id, [], $data['reason']);

            return $approval;
        });

        return new JsonResponse(['approval_ref' => $approval->id, 'status' => $approval->status]);
    }

    public function assignments(Request $request): JsonResponse
    {
        $query = CentralAssignment::query();

        return new JsonResponse(Paginator::cursor($query, $request, fn (CentralAssignment $a) => [
            'assignment_id' => $a->id, 'user_id' => $a->user_id, 'role' => Role::query()->whereKey($a->role_id)->value('code'),
            'expires_at' => $a->expires_at, 'created_at' => $a->created_at,
        ]));
    }

    public function assign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'role_id' => ['required', 'integer'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'justification' => ['required', 'string', 'min:10', 'max:2000'],
            'approval_ref' => ['required', 'integer'],
        ]);
        $this->assertGrantable($data['user_id'], $data['role_id'], $request);

        $assignment = DB::transaction(function () use ($data) {
            $approval = CentralRoleApproval::query()->lockForUpdate()->find($data['approval_ref']);
            if ($approval === null || $approval->status !== 'approved' || $approval->user_id !== (int) $data['user_id'] || $approval->role_id !== (int) $data['role_id']) {
                throw ApiException::rule('APPROVAL_REQUIRED', 'Une approbation distincte valide est requise pour ce privilège.', ['approval_ref' => ['Approbation invalide.']]);
            }
            if (CentralAssignment::query()->where('user_id', $data['user_id'])->where('role_id', $data['role_id'])->exists()) {
                throw ApiException::conflict('ALREADY_ASSIGNED', 'Ce rôle central est déjà attribué.');
            }
            $assignment = CentralAssignment::query()->create(['user_id' => $data['user_id'], 'role_id' => $data['role_id'],
                'expires_at' => $data['expires_at'] ?? $approval->expires_at]);
            $approval->status = 'used';
            $approval->save();
            Audit::record('central_role.assigned', 'central_assignment', $assignment->id, ['user_id' => $assignment->user_id,
                'role_id' => $assignment->role_id, 'approval_ref' => $approval->id, 'expires_at' => $assignment->expires_at], $data['justification']);

            return $assignment;
        });

        return new JsonResponse(['assignment_id' => $assignment->id, 'status' => 'active'], 201);
    }

    public function revoke(Request $request, string $id): Response
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']]);
        DB::transaction(function () use ($data, $id) {
            $assignment = CentralAssignment::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            Audit::record('central_role.revoked', 'central_assignment', $assignment->id, ['user_id' => $assignment->user_id, 'role_id' => $assignment->role_id], $data['reason']);
            $assignment->delete();
        });

        return response()->noContent();
    }

    private function assertGrantable(int $userId, int $roleId, Request $request): void
    {
        if ($userId === $request->user()->id) {
            throw ApiException::forbidden('Aucun agent ne s’octroie son propre privilège.', 'SELF_GRANT_FORBIDDEN');
        }
        $role = Role::query()->find($roleId);
        if ($role === null || $role->scope !== 'central') {
            throw ApiException::rule('VALIDATION_FAILED', 'Rôle central inconnu.', ['role_id' => ['Rôle central attendu.']]);
        }
        if (User::query()->whereKey($userId)->doesntExist()) {
            throw ApiException::rule('VALIDATION_FAILED', 'Compte inconnu.', ['user_id' => ['Introuvable.']]);
        }
    }
}
