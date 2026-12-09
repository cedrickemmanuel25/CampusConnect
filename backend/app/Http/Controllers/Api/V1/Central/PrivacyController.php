<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\PrivacyRequest;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CEN-06 — demandes de droits (accès, rectification, opposition, effacement). La demande est
 * instruite et motivée : une décision consigne motif, échéance et preuve de réponse, sans aucune
 * purge automatique (T-CEN-06). L'identité est référencée a minima (requester_ref).
 */
class PrivacyController extends Controller
{
    public const TYPES = ['access', 'rectification', 'objection', 'erasure'];

    /** Décision → statut. « route » transmet au responsable de traitement de l'établissement. */
    private const DECISIONS = ['route' => 'routed', 'accept' => 'closed', 'partial' => 'closed', 'refuse' => 'closed'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['received', 'routed', 'closed'])]]);
        $query = PrivacyRequest::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (PrivacyRequest $r) => [
            'id' => $r->id, 'request_type' => $r->request_type, 'requester_ref' => $r->requester_ref, 'institution_id' => $r->institution_id,
            'deadline_at' => $r->deadline_at, 'assigned_to' => $r->assigned_to, 'status' => $r->status, 'decision' => $r->decision,
            'reason' => $r->reason, 'evidence_ref' => $r->evidence_ref, 'revision' => $r->revision, 'created_at' => $r->created_at,
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'request_type' => ['required', Rule::in(self::TYPES)],
            'requester_ref' => ['required', 'string', 'max:191'],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'deadline_at' => ['required', 'date', 'after:now'],
        ]);
        $privacy = PrivacyRequest::query()->create($data + ['status' => 'received', 'assigned_to' => $request->user()->id, 'revision' => 1]);
        Audit::record('privacy_request.received', 'privacy_request', $privacy->id, ['type' => $privacy->request_type], institutionId: $privacy->institution_id);

        return new JsonResponse(['request_id' => $privacy->id, 'status' => $privacy->status], 201);
    }

    public function decide(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(self::DECISIONS))],
            'reason' => ['required', 'string', 'min:3', 'max:5000'],
            'evidence_ref' => ['nullable', 'string', 'max:191'],
            'revision' => ['required', 'integer'],
        ]);
        $privacy = DB::transaction(function () use ($data, $id) {
            $privacy = PrivacyRequest::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            Revision::check($privacy, $data['revision']);
            if ($privacy->status === 'closed') {
                throw ApiException::conflict('ALREADY_CLOSED', 'Cette demande est déjà clôturée.');
            }
            if ($data['decision'] === 'route' && $privacy->institution_id === null) {
                throw ApiException::rule('INSTITUTION_REQUIRED', 'Le routage exige l’établissement responsable du traitement.');
            }
            if ($data['decision'] !== 'route' && empty($data['evidence_ref'])) {
                throw ApiException::rule('EVIDENCE_REQUIRED', 'La preuve de réponse sécurisée doit être référencée.', ['evidence_ref' => ['Requis pour une décision finale.']]);
            }
            $privacy->status = self::DECISIONS[$data['decision']];
            $privacy->decision = $data['decision'];
            $privacy->reason = $data['reason'];
            $privacy->evidence_ref = $data['evidence_ref'] ?? $privacy->evidence_ref;
            Revision::bump($privacy);
            $privacy->save();
            Audit::record("privacy_request.{$data['decision']}", 'privacy_request', $privacy->id, ['evidence_ref' => $privacy->evidence_ref],
                $data['reason'], $privacy->institution_id);

            return $privacy;
        });

        return new JsonResponse(['request_id' => $privacy->id, 'status' => $privacy->status, 'revision' => $privacy->revision]);
    }
}
