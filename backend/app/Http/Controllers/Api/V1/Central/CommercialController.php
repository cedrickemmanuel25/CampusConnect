<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Domain\Audit\Audit;
use App\Domain\Central\Entitlements;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Status;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CommercialPlan;
use App\Models\Institution;
use App\Models\InstitutionContract;
use App\Models\InstitutionEntitlement;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CEN-01 (offres commerciales, contrats) et F-CEN-02 (modules et quotas).
 * Le contrat est indépendant de la décision académique : son expiration ou sa clôture ne supprime
 * aucune donnée (T-CEN-01) ; les droits techniques se règlent séparément (central.entitlement.manage).
 */
class CommercialController extends Controller
{
    private const CONTRACT_FLOW = [
        'draft' => ['active', 'cancelled'],
        'active' => ['expired', 'terminated'],
    ];

    /* ---------------------------------------------------------------- offres commerciales */

    public function plans(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['draft', 'approved', 'archived'])]]);
        $query = CommercialPlan::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (CommercialPlan $p) => [
            'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'pricing_data' => $p->pricing_data, 'modules' => $p->modules,
            'status' => $p->status, 'revision' => $p->revision,
        ]));
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:191'],
            'pricing_data' => ['required', 'array'],
            'modules' => ['present', 'array'],
            'modules.*' => ['string', 'distinct', Rule::in(array_keys(Entitlements::MODULES))],
        ]);
        $plan = DB::transaction(function () use ($data) {
            $revision = (int) CommercialPlan::query()->where('code', $data['code'])->lockForUpdate()->max('revision') + 1;
            $plan = CommercialPlan::query()->create($data + ['status' => 'draft', 'revision' => $revision]);
            Audit::record('commercial_plan.created', 'commercial_plan', $plan->id, ['code' => $plan->code, 'revision' => $revision]);

            return $plan;
        });

        return new JsonResponse(['plan_id' => $plan->id, 'status' => $plan->status, 'revision' => $plan->revision], 201);
    }

    /** Un tarif non approuvé reste brouillon ; l'approbateur est distinct de l'auteur (proposition, KNOWN_ISSUES). */
    public function updatePlan(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'archived'])], 'revision' => ['required', 'integer']]);
        $plan = DB::transaction(function () use ($data, $id, $request) {
            $plan = CommercialPlan::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            Revision::check($plan, $data['revision']);
            $from = ['approved' => ['draft'], 'archived' => ['draft', 'approved']][$data['status']];
            if (! in_array($plan->status, $from, true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Changement de statut impossible pour cette offre.');
            }
            if ($data['status'] === 'approved') {
                $author = AuditLog::query()->where('action', 'commercial_plan.created')->where('object_id', $plan->id)->value('actor_id');
                if ($author === $request->user()->id) {
                    throw ApiException::forbidden('L’auteur de l’offre ne peut pas l’approuver.', 'DISTINCT_APPROVER_REQUIRED');
                }
            }
            $plan->status = $data['status'];
            $plan->save();
            Audit::record("commercial_plan.{$plan->status}", 'commercial_plan', $plan->id, []);

            return $plan;
        });

        return new JsonResponse(['plan_id' => $plan->id, 'status' => $plan->status, 'revision' => $plan->revision]);
    }

    /* ---------------------------------------------------------------- contrats */

    public function contracts(Request $request): JsonResponse
    {
        $request->validate(['institution_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['draft', 'active', 'expired', 'terminated', 'cancelled'])]]);
        $query = InstitutionContract::query()
            ->when($request->query('institution_id'), fn ($q, $i) => $q->where('institution_id', $i))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (InstitutionContract $c) => $this->contractView($c), 'contracts'));
    }

    public function storeContract(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'plan_id' => ['required', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'seats' => ['required', 'integer', 'min:1'],
            'amount_xof' => ['required', 'integer', 'min:0'],
            'contract_file_id' => ['nullable', 'integer'],
        ]);
        $institution = Institution::query()->find($data['institution_id'])
            ?? throw ApiException::rule('VALIDATION_FAILED', 'Établissement inconnu.', ['institution_id' => ['Introuvable.']]);
        if ($institution->status !== Status::INSTITUTION_ACTIVE) {
            throw ApiException::rule('INSTITUTION_NOT_APPROVED', 'L’établissement doit être approuvé.', ['institution_id' => ['Non approuvé.']]);
        }
        $plan = CommercialPlan::query()->find($data['plan_id']);
        if ($plan === null || $plan->status !== 'approved') {
            throw ApiException::rule('PLAN_NOT_APPROVED', 'L’offre commerciale doit être approuvée.', ['plan_id' => ['Offre non approuvée.']]);
        }
        $this->assertFile($data['contract_file_id'] ?? null, $request);

        $contract = DB::transaction(function () use ($data) {
            $contract = InstitutionContract::query()->create([
                'institution_id' => $data['institution_id'], 'plan_id' => $data['plan_id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'seat_count' => $data['seats'], 'amount_xof' => $data['amount_xof'], 'contract_file_id' => $data['contract_file_id'] ?? null,
                'status' => 'draft', 'revision' => 1,
            ]);
            Audit::record('contract.created', 'institution_contract', $contract->id, ['plan_id' => $contract->plan_id], institutionId: $contract->institution_id);

            return $contract;
        });

        return new JsonResponse(['contract_id' => $contract->id, 'status' => $contract->status], 201);
    }

    public function updateContract(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'expired', 'terminated', 'cancelled'])],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'revision' => ['required', 'integer'],
            'contract_file_id' => ['nullable', 'integer'],
        ]);
        $this->assertFile($data['contract_file_id'] ?? null, $request);
        $contract = DB::transaction(function () use ($data, $id) {
            $contract = InstitutionContract::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            Revision::check($contract, $data['revision']);
            if (! in_array($data['status'], self::CONTRACT_FLOW[$contract->status] ?? [], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Changement de statut impossible pour ce contrat.');
            }
            if (isset($data['contract_file_id'])) {
                $contract->contract_file_id = $data['contract_file_id'];
            }
            if ($data['status'] === 'active' && $contract->contract_file_id === null) {
                throw ApiException::rule('SIGNED_CONTRACT_REQUIRED', 'Le contrat signé doit être joint avant activation.', ['contract_file_id' => ['Requis.']]);
            }
            // Clôture ou expiration : aucune donnée académique n'est supprimée (T-CEN-01).
            $contract->status = $data['status'];
            Revision::bump($contract);
            $contract->save();
            Audit::record("contract.{$contract->status}", 'institution_contract', $contract->id, [], $data['reason'], $contract->institution_id);

            return $contract;
        });

        return new JsonResponse(['contract_id' => $contract->id, 'status' => $contract->status, 'revision' => $contract->revision]);
    }

    /* ---------------------------------------------------------------- modules et quotas (F-CEN-02) */

    public function entitlements(string $id): JsonResponse
    {
        $institution = Institution::query()->find($id) ?? throw ApiException::notFound();

        return new JsonResponse($this->entitlementState($institution->id));
    }

    /** Projection locale séparée : lecture seule pour l'administrateur de l'établissement. */
    public function localEntitlements(int $institution): JsonResponse
    {
        return new JsonResponse($this->entitlementState($institution));
    }

    public function updateEntitlements(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'modules' => ['required', 'array', 'min:1'],
            'modules.*.code' => ['required', 'string', 'distinct', Rule::in(array_keys(Entitlements::MODULES))],
            'modules.*.enabled' => ['required', 'boolean'],
            'storage_limit_bytes' => ['nullable', 'integer', 'min:0'],
            'seat_limit' => ['nullable', 'integer', 'min:0'],
            'effective_at' => ['required', 'date'],
            'revision' => ['required', 'integer'],
        ]);
        $institution = Institution::query()->find($id) ?? throw ApiException::notFound();
        if ($institution->status !== Status::INSTITUTION_ACTIVE) {
            throw ApiException::rule('INSTITUTION_NOT_ACTIVE', 'L’établissement doit être actif.');
        }

        $revision = DB::transaction(function () use ($data, $institution) {
            Institution::query()->whereKey($institution->id)->lockForUpdate()->first();
            $current = Entitlements::revision($institution->id);
            if ($current !== (int) $data['revision']) {
                throw ApiException::revisionConflict($current);
            }
            $next = $current + 1;
            $before = Entitlements::current($institution->id);
            foreach ($data['modules'] as $module) {
                InstitutionEntitlement::query()->create([
                    'institution_id' => $institution->id, 'module_code' => $module['code'], 'enabled' => $module['enabled'],
                    'storage_limit_bytes' => $data['storage_limit_bytes'] ?? null, 'seat_limit' => $data['seat_limit'] ?? null,
                    'effective_at' => $data['effective_at'], 'revision' => $next,
                ]);
            }
            Audit::record('entitlements.updated', 'institution', $institution->id, ['revision' => $next, 'modules' => $data['modules'],
                'storage_limit_bytes' => $data['storage_limit_bytes'] ?? null, 'seat_limit' => $data['seat_limit'] ?? null,
                'effective_at' => $data['effective_at']], institutionId: $institution->id);

            // Prévenir l'établissement avant une limitation (module désactivé).
            $disabled = collect($data['modules'])->filter(fn ($m) => ! $m['enabled'] && ($before[$m['code']]->enabled ?? true))->pluck('code')->all();
            if ($disabled !== []) {
                Outbox::emit('entitlements.limited', "institution.{$institution->id}.entitlements.r{$next}", $this->institutionAdmins($institution->id),
                    'institution', $institution->id, $institution->id, ['modules' => $disabled, 'effective_at' => $data['effective_at']]);
            }

            return $next;
        });

        return new JsonResponse(['entitlements' => $this->entitlementState($institution->id)['entitlements'], 'revision' => $revision]);
    }

    /* ---------------------------------------------------------------- interne */

    private function entitlementState(int $institutionId): array
    {
        $current = Entitlements::current($institutionId);
        $scheduled = InstitutionEntitlement::query()->where('institution_id', $institutionId)
            ->where('effective_at', '>', now()->format('Y-m-d H:i:s.u'))->orderBy('effective_at')->get();
        $view = fn (InstitutionEntitlement $e) => ['module_code' => $e->module_code, 'enabled' => (bool) $e->enabled,
            'storage_limit_bytes' => $e->storage_limit_bytes, 'seat_limit' => $e->seat_limit, 'effective_at' => $e->effective_at, 'revision' => $e->revision];

        return [
            'entitlements' => collect(array_keys(Entitlements::MODULES))->map(fn ($code) => isset($current[$code])
                ? $view($current[$code]) : ['module_code' => $code, 'enabled' => true, 'storage_limit_bytes' => null, 'seat_limit' => null, 'effective_at' => null, 'revision' => 0])->all(),
            'scheduled' => $scheduled->map($view)->all(),
            'usage' => [
                'storage_bytes' => (int) StoredFile::query()->where('institution_id', $institutionId)->sum('size_bytes'),
                'active_members' => DB::table('institution_users')->where('institution_id', $institutionId)->where('status', Status::MEMBERSHIP_ACTIVE)->count(),
            ],
            'revision' => Entitlements::revision($institutionId),
        ];
    }

    /** @return list<int> */
    private function institutionAdmins(int $institutionId): array
    {
        return DB::table('role_assignments as ra')->join('roles as r', 'r.id', '=', 'ra.role_id')
            ->join('institution_users as iu', 'iu.id', '=', 'ra.membership_id')
            ->where('ra.institution_id', $institutionId)->where('r.code', 'institution_admin')->where('iu.status', Status::MEMBERSHIP_ACTIVE)
            ->pluck('iu.user_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private function assertFile(?int $fileId, Request $request): void
    {
        FileStore::assertOwned($fileId, (int) $request->user()->id, null, 'contract_file_id');
    }

    private function contractView(InstitutionContract $c): array
    {
        return ['id' => $c->id, 'institution_id' => $c->institution_id, 'plan_id' => $c->plan_id, 'starts_on' => $c->starts_on,
            'ends_on' => $c->ends_on, 'seats' => $c->seat_count, 'amount_xof' => $c->amount_xof, 'contract_file_id' => $c->contract_file_id,
            'status' => $c->status, 'revision' => $c->revision];
    }
}
