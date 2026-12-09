<?php

namespace App\Http\Controllers\Api\V1\Services;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Membership;
use App\Models\RequestAttachment;
use App\Models\RequestEvent;
use App\Models\ServiceRequest;
use App\Models\ServiceType;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * F-DEM-01 / F-DEM-02 — Démarches administratives (RG-13). Une demande appartient à son auteur et
 * à son service ; l'agent assigné instruit ; chaque transition conserve auteur, date, motif et
 * visibilité ; les notes internes ne sont pas visibles du demandeur. L'étudiant ne voit que ses
 * demandes (T-DEM-01) ; un agent non affecté ne lit pas les pièces (T-DEM-02, FileAccess).
 * Aucun paiement intégré.
 */
class ServiceRequestController extends ApiController
{
    /** Transitions autorisées (statut courant → statuts cibles). */
    private const FLOW = [
        'submitted' => ['assigned'],
        'assigned' => ['info_requested', 'approved', 'rejected', 'assigned'],
        'info_requested' => ['assigned'],
        'approved' => ['closed'],
        'rejected' => ['closed'],
        'closed' => ['reopened'],
        'reopened' => ['assigned'],
    ];

    /* ---------------------------------------------------------------- types de démarche */

    public function types(): JsonResponse
    {
        $items = $this->localQuery(ServiceType::class)->where('active', true)->orderBy('name')->get()
            ->map(fn (ServiceType $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'requirements' => $t->requirements ?? []]);

        return new JsonResponse(['items' => $items->all()]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:191'],
            'requirements' => ['present', 'array', 'max:20'],
            'requirements.*' => ['string', 'max:191'],
        ]);
        if ($this->localQuery(ServiceType::class)->where('code', $data['code'])->exists()) {
            throw ApiException::rule('DUPLICATE_CODE', 'Ce code de démarche existe déjà.', ['code' => ['Code déjà utilisé.']]);
        }
        $type = ServiceType::query()->create(['institution_id' => $this->institutionId(), 'active' => true] + $data);
        Audit::record('service_type.created', 'service_type', $type->id, ['code' => $type->code], institutionId: $type->institution_id);

        return $this->created(['service_type_id' => $type->id]);
    }

    /* ---------------------------------------------------------------- demandes */

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(array_keys(self::FLOW))]]);
        $agent = $this->context()->can('service_requests.process');
        $query = $this->localQuery(ServiceRequest::class)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($agent, fn ($q) => $q->where(fn ($w) => $w->where('assigned_to', $this->membershipId())->orWhereNull('assigned_to')),
                fn ($q) => $q->where('requester_id', $this->membershipId()))
            ->orderByDesc('id');

        return new JsonResponse(Paginator::cursor($query, $request, fn (ServiceRequest $r) => $this->present($r, $agent)));
    }

    public function show(int $institution, string $id): JsonResponse
    {
        [$request, $agent] = $this->readable($id);
        $events = RequestEvent::query()->where('institution_id', $request->institution_id)->where('request_id', $request->id)
            ->when(! $agent, fn ($q) => $q->where('visibility', 'public'))->orderBy('id')
            ->get(['id', 'actor_id', 'status', 'reason', 'visibility', 'created_at']);
        $attachments = $this->canReadAttachments($request)
            ? RequestAttachment::query()->where('institution_id', $request->institution_id)->where('request_id', $request->id)->pluck('file_id')->all()
            : null;

        return new JsonResponse($this->present($request, $agent) + ['events' => $events->all(), 'attachment_file_ids' => $attachments]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_type_id' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:5000'],
            'attachments' => ['present', 'array', 'max:10'],
            'attachments.*' => ['integer', 'distinct'],
        ]);
        foreach ($data['attachments'] as $k => $fileId) {
            FileStore::assertOwned((int) $fileId, $request->user()->id, $this->institutionId(), "attachments.{$k}");
        }
        if (LocalScope::activeEnrollments($this->context())->isEmpty()) {
            throw ApiException::rule('NOT_ELIGIBLE', 'Une inscription active est requise pour déposer une demande.');
        }

        $serviceRequest = DB::transaction(function () use ($data) {
            $i = $this->institutionId();
            $type = $this->localQuery(ServiceType::class)->whereKey($data['service_type_id'])->where('active', true)->first()
                ?? throw ApiException::rule('INVALID_REFERENCE', 'Démarche indisponible.', ['service_type_id' => ['Valeur inconnue.']]);
            do {
                $reference = 'DEM-'.strtoupper(Str::random(8));
            } while (ServiceRequest::query()->where('institution_id', $i)->where('reference', $reference)->exists());
            $serviceRequest = ServiceRequest::query()->create(['institution_id' => $i, 'service_type_id' => $type->id,
                'requester_id' => $this->membershipId(), 'reference' => $reference, 'description' => $data['description'], 'status' => 'submitted']);
            foreach ($data['attachments'] as $fileId) {
                RequestAttachment::query()->create(['institution_id' => $i, 'request_id' => $serviceRequest->id, 'file_id' => $fileId]);
            }
            $this->event($serviceRequest, 'submitted', null, 'public');

            return $serviceRequest;
        });

        return $this->created(['reference' => $serviceRequest->reference, 'request_id' => $serviceRequest->id, 'status' => $serviceRequest->status,
            'revision' => Revision::stamp($serviceRequest)]);
    }

    /**
     * Instruction : prise en charge (assigned), demande de complément, décision, clôture,
     * réouverture tracée. Le demandeur ne peut que répondre à une demande de complément.
     * Une note interne (visibility = internal) conserve le statut.
     */
    public function transition(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'max:24'],
            'reason' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['nullable', Rule::in(['public', 'internal'])],
            'assignee_id' => ['nullable', 'integer'],
            'result_file_id' => ['nullable', 'integer'],
            'appointment_at' => ['nullable', 'date', 'after:now'],
            'revision' => ['required', 'integer'],
        ]);
        FileStore::assertOwned($data['result_file_id'] ?? null, $request->user()->id, $this->institutionId(), 'result_file_id');

        $serviceRequest = DB::transaction(function () use ($data, $id) {
            $serviceRequest = $this->local(ServiceRequest::class, $id, true);
            Revision::checkStamp($serviceRequest, $data['revision']);
            $me = $this->membershipId();
            $isRequester = $serviceRequest->requester_id === $me;
            $isAgent = $this->context()->can('service_requests.process');
            $visibility = $data['visibility'] ?? 'public';

            if ($data['status'] === $serviceRequest->status && $visibility === 'internal') {
                // Note interne de l'agent assigné : aucun changement d'état.
                $this->assertAssigned($serviceRequest);
                if (empty($data['reason'])) {
                    throw ApiException::rule('REASON_REQUIRED', 'Contenu de la note requis.', ['reason' => ['Obligatoire.']]);
                }
                $this->event($serviceRequest, $serviceRequest->status, $data['reason'], 'internal');

                return $serviceRequest;
            }
            if (! in_array($data['status'], self::FLOW[$serviceRequest->status] ?? [], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Transition non autorisée.', ['status' => ["État actuel : {$serviceRequest->status}."]]);
            }
            if ($isRequester && ! $isAgent) {
                // Le demandeur répond à une demande de complément uniquement.
                if (! ($serviceRequest->status === 'info_requested' && $data['status'] === 'assigned')) {
                    throw ApiException::notFound();
                }
            } elseif (! $isAgent) {
                throw ApiException::notFound();
            } elseif ($data['status'] === 'assigned' && in_array($serviceRequest->status, ['submitted', 'reopened', 'assigned'], true)) {
                // Routage : prise en charge ou réaffectation à un agent habilité de l'institution.
                $assignee = (int) ($data['assignee_id'] ?? $me);
                if ($serviceRequest->assigned_to !== null && $serviceRequest->assigned_to !== $me) {
                    throw ApiException::notFound();
                }
                if (! Membership::query()->where('institution_id', $serviceRequest->institution_id)->whereKey($assignee)->where('status', 'active')->exists()) {
                    throw ApiException::rule('INVALID_REFERENCE', 'Agent inconnu.', ['assignee_id' => ['Valeur inconnue.']]);
                }
                $serviceRequest->assigned_to = $assignee;
            } else {
                $this->assertAssigned($serviceRequest);
            }
            if (in_array($data['status'], ['info_requested', 'rejected', 'reopened'], true) && empty($data['reason'])) {
                throw ApiException::rule('REASON_REQUIRED', 'Motif obligatoire.', ['reason' => ['Obligatoire pour cette transition.']]);
            }
            if ($data['status'] === 'approved') {
                $serviceRequest->result_file_id = $data['result_file_id'] ?? $serviceRequest->result_file_id;
                $serviceRequest->appointment_at = $data['appointment_at'] ?? $serviceRequest->appointment_at;
            }
            $serviceRequest->status = $data['status'];
            $serviceRequest->save();
            $this->event($serviceRequest, $data['status'], $data['reason'] ?? null, 'public');
            if (! $isRequester) {
                Outbox::emit('service_request.updated', "service_request.{$serviceRequest->id}.".RequestEvent::query()->where('request_id', $serviceRequest->id)->max('id'),
                    Recipients::memberships([$serviceRequest->requester_id]), 'service_request', $serviceRequest->id, $serviceRequest->institution_id);
            }
            Audit::record('service_request.'.$data['status'], 'service_request', $serviceRequest->id, ['reference' => $serviceRequest->reference],
                $data['reason'] ?? null, $serviceRequest->institution_id);

            return $serviceRequest;
        });

        return new JsonResponse(['reference' => $serviceRequest->reference, 'status' => $serviceRequest->status, 'revision' => Revision::stamp($serviceRequest->refresh())]);
    }

    /* ---------------------------------------------------------------- internes */

    /** @return array{0: ServiceRequest, 1: bool} demande du demandeur, ou de l'agent assigné / routeur. */
    private function readable(string $id): array
    {
        $request = $this->local(ServiceRequest::class, $id);
        if ($request->requester_id === $this->membershipId()) {
            return [$request, false];
        }
        if ($this->context()->can('service_requests.process') && ($request->assigned_to === null || $request->assigned_to === $this->membershipId())) {
            return [$request, true];
        }
        throw ApiException::notFound();
    }

    private function canReadAttachments(ServiceRequest $r): bool
    {
        return $r->requester_id === $this->membershipId() || $r->assigned_to === $this->membershipId();
    }

    private function assertAssigned(ServiceRequest $r): void
    {
        if ($r->assigned_to !== $this->membershipId()) {
            throw ApiException::notFound();
        }
    }

    private function event(ServiceRequest $r, string $status, ?string $reason, string $visibility): void
    {
        RequestEvent::query()->create(['institution_id' => $r->institution_id, 'request_id' => $r->id, 'actor_id' => $this->membershipId(),
            'status' => $status, 'reason' => $reason, 'visibility' => $visibility]);
    }

    private function present(ServiceRequest $r, bool $agent): array
    {
        return ['id' => $r->id, 'reference' => $r->reference, 'service_type_id' => $r->service_type_id, 'description' => $r->description,
            'status' => $r->status, 'appointment_at' => $r->appointment_at, 'has_result' => $r->result_file_id !== null,
            'result_file_id' => $r->result_file_id, 'created_at' => $r->created_at, 'revision' => Revision::stamp($r)]
            + ($agent ? ['requester_id' => $r->requester_id, 'assigned_to' => $r->assigned_to] : []);
    }
}
