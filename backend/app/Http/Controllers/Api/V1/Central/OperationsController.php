<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Domain\Audit\Audit;
use App\Domain\Notifications\Outbox;
use App\Domain\Students\StudentImport;
use App\Http\Controllers\Controller;
use App\Jobs\AnalyseStudentImport;
use App\Models\ImportJob;
use App\Models\OperationalIncident;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * F-CEN-03 (exploitation, incidents, stockage) et F-CEN-05 (imports). La vue centrale n'affiche
 * que des métadonnées techniques et des compteurs : aucune note, aucun dossier nominatif, aucune
 * pièce (T-CEN-03, F-CEN-05). Une mesure non collectée est rendue « unavailable », jamais inventée.
 */
class OperationsController extends Controller
{
    /** Services distingués (T-CEN-03 : file bloquée ≠ stockage). */
    public const SERVICES = ['api', 'database', 'queue', 'storage', 'backup', 'notifications', 'integrations'];

    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    private const FLOW = [
        'open' => ['investigating', 'resolved'],
        'investigating' => ['resolved'],
        'resolved' => ['closed', 'investigating'],
    ];

    public function storeIncident(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', Rule::in(self::SERVICES)],
            'severity' => ['required', Rule::in(self::SEVERITIES)],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'summary' => ['required', 'string', 'max:255'],
            'metric_ref' => ['nullable', 'string', 'max:191'],
        ]);
        $incident = OperationalIncident::query()->create($data + ['status' => 'open']);
        Audit::record('incident.opened', 'operational_incident', $incident->id, ['service' => $incident->service, 'severity' => $incident->severity]);

        return new JsonResponse(['incident_id' => $incident->id, 'status' => $incident->status], 201);
    }

    public function updateIncident(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'investigating', 'resolved', 'closed'])],
            'assigned_to' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        if (isset($data['assigned_to']) && ! $this->isOpsAgent($data['assigned_to'])) {
            throw ApiException::rule('VALIDATION_FAILED', 'L’assigné doit disposer du rôle exploitation.', ['assigned_to' => ['Agent invalide.']]);
        }
        $incident = DB::transaction(function () use ($data, $id) {
            $incident = OperationalIncident::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            if ($data['status'] !== $incident->status && ! in_array($data['status'], self::FLOW[$incident->status] ?? [], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Changement de statut impossible pour cet incident.');
            }
            $incident->status = $data['status'];
            if (array_key_exists('assigned_to', $data)) {
                $incident->assigned_to = $data['assigned_to'];
            }
            $incident->resolved_at = in_array($incident->status, ['resolved', 'closed'], true) ? ($incident->resolved_at ?? now()) : null;
            $incident->save();
            // Le motif sert de preuve de retour à la normale à la résolution / clôture.
            Audit::record("incident.{$incident->status}", 'operational_incident', $incident->id, ['assigned_to' => $incident->assigned_to], $data['reason']);
            if ($incident->assigned_to !== null) {
                Outbox::emit('incident.assigned', "incident.{$incident->id}.{$incident->status}.".now()->format('YmdHisu'), [$incident->assigned_to],
                    'operational_incident', $incident->id);
            }

            return $incident;
        });

        return new JsonResponse(['incident_id' => $incident->id, 'status' => $incident->status]);
    }

    public function health(Request $request): JsonResponse
    {
        $request->validate([
            'period' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}\/\d{4}-\d{2}-\d{2}$/'],
            'institution_id' => ['nullable', 'integer'],
        ]);
        $institutionId = $request->query('institution_id');
        [$from, $to] = $request->query('period') ? explode('/', (string) $request->query('period')) : [null, null];

        $incidents = OperationalIncident::query()
            ->when($institutionId, fn ($q, $i) => $q->where(fn ($w) => $w->where('institution_id', $i)->orWhereNull('institution_id')))
            ->when($from, fn ($q) => $q->whereBetween('created_at', ["{$from} 00:00:00", "{$to} 23:59:59.999999"]), fn ($q) => $q->where('status', '<>', 'closed'))
            ->orderByDesc('id')->limit(100)->get()
            ->map(fn (OperationalIncident $i) => ['id' => $i->id, 'service' => $i->service, 'severity' => $i->severity, 'summary' => $i->summary,
                'institution_id' => $i->institution_id, 'metric_ref' => $i->metric_ref, 'assigned_to' => $i->assigned_to, 'status' => $i->status,
                'created_at' => $i->created_at, 'resolved_at' => $i->resolved_at]);

        $oldest = DB::table('jobs')->min('created_at');

        return new JsonResponse([
            'metrics' => [
                'database' => ['status' => 'ok'],
                'queue' => ['status' => 'measured', 'pending' => DB::table('jobs')->count(), 'failed' => DB::table('failed_jobs')->count(),
                    'oldest_pending_seconds' => $oldest === null ? null : max(0, now()->timestamp - (int) $oldest)],
                'notifications' => ['status' => 'measured', 'outbox_pending' => DB::table('outbox_events')->where('status', Outbox::PENDING)->count(),
                    'outbox_failed' => DB::table('outbox_events')->where('status', Outbox::FAILED)->count()],
                'storage' => ['status' => 'measured',
                    'used_bytes' => (int) StoredFile::query()->when($institutionId, fn ($q, $i) => $q->where('institution_id', $i))->sum('size_bytes'),
                    'files' => StoredFile::query()->when($institutionId, fn ($q, $i) => $q->where('institution_id', $i))->count()],
                'imports' => ['status' => 'measured', 'failed' => ImportJob::query()->when($institutionId, fn ($q, $i) => $q->where('institution_id', $i))
                    ->where('status', StudentImport::FAILED)->count()],
                // Aucune télémétrie de disponibilité/latence ni supervision des sauvegardes n'est branchée.
                'availability' => ['status' => 'unavailable'],
                'latency' => ['status' => 'unavailable'],
                'backup' => ['status' => 'unavailable'],
            ],
            'incidents' => $incidents->all(),
        ]);
    }

    /* ---------------------------------------------------------------- imports (F-CEN-05) */

    public function importJobs(Request $request): JsonResponse
    {
        $request->validate(['institution_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in([StudentImport::QUEUED, StudentImport::VALIDATED, StudentImport::COMPLETED, StudentImport::FAILED])]]);
        $query = ImportJob::query()
            ->when($request->query('institution_id'), fn ($q, $i) => $q->where('institution_id', $i))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        // Métadonnées et compteurs agrégés seulement : ni lignes, ni fichier source, ni correspondance de colonnes.
        return new JsonResponse(Paginator::cursor($query, $request, fn (ImportJob $j) => [
            'id' => $j->id, 'institution_id' => $j->institution_id, 'source_system' => 'csv_upload', 'status' => $j->status,
            'counts' => $j->summary['counts'] ?? null, 'rows' => $j->summary['rows'] ?? null,
            'error_code' => $j->status === StudentImport::FAILED ? 'IMPORT_FAILED' : null,
            'created_at' => $j->created_at, 'updated_at' => $j->updated_at,
        ], 'job_summaries'));
    }

    public function retryImport(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000'], 'expected_status' => ['required', 'string', 'max:24']]);
        $job = DB::transaction(function () use ($data, $id) {
            $job = ImportJob::query()->lockForUpdate()->find($id) ?? throw ApiException::notFound();
            if ($job->status !== $data['expected_status']) {
                throw ApiException::conflict('STATUS_CHANGED', 'Le traitement a changé d’état depuis la consultation.', ['expected_status' => ["Statut actuel : {$job->status}."]]);
            }
            // T-CEN-05 : relancer un import terminé ne crée aucun doublon — seul un échec est relancé.
            if ($job->status !== StudentImport::FAILED) {
                throw ApiException::conflict('NOT_RETRYABLE', 'Seul un import en échec peut être relancé.');
            }
            $job->status = StudentImport::QUEUED;
            $job->save();
            Audit::record('import.retried', 'import_job', $job->id, [], $data['reason'], $job->institution_id);
            AnalyseStudentImport::dispatch($job->id)->afterCommit();

            return $job;
        });

        return new JsonResponse(['job_id' => $job->id, 'status' => $job->fresh()->status], 202);
    }

    private function isOpsAgent(int $userId): bool
    {
        return DB::table('central_assignments as ca')->join('role_permissions as rp', 'rp.role_id', '=', 'ca.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('p.code', 'central.ops.manage')->where('ca.user_id', $userId)
            ->where(fn ($q) => $q->whereNull('ca.expires_at')->orWhere('ca.expires_at', '>', now()))->exists();
    }
}
