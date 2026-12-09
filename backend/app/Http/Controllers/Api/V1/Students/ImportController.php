<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Domain\Audit\Audit;
use App\Domain\Students\StudentImport;
use App\Http\Controllers\Api\V1\ApiController;
use App\Jobs\AnalyseStudentImport;
use App\Models\ImportJob;
use App\Models\ImportRow;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** F-ETU-01 : POST /import-jobs (202, analyse asynchrone), suivi et confirmation après contrôle. */
class ImportController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source_file_id' => ['required', 'integer'],
            'source_hash' => ['required', 'string', 'size:64'],
            'mapping' => ['required', 'array:'.implode(',', StudentImport::FIELDS)],
            'mapping.matricule' => ['required', 'string', 'max:100'],
            'mapping.first_name' => ['required', 'string', 'max:100'],
            'mapping.last_name' => ['required', 'string', 'max:100'],
            'mapping.source_ref' => ['nullable', 'string', 'max:100'],
        ]);
        $i = $this->institutionId();
        $file = StoredFile::query()->whereKey($data['source_file_id'])->where('institution_id', $i)
            ->where('owner_user_id', $request->user()->id)->where('scan_status', 'clean')->first()
            ?? throw ApiException::rule('FILE_NOT_FOUND', 'Fichier source introuvable.', ['source_file_id' => ['Fichier inconnu.']]);
        $actual = hash('sha256', Storage::disk(config('campus.files.disk'))->get($file->storage_key) ?? '');
        if (! hash_equals($actual, strtolower($data['source_hash']))) {
            throw ApiException::rule('HASH_MISMATCH', 'L\'empreinte ne correspond pas au fichier.', ['source_hash' => ['Empreinte SHA-256 incorrecte.']]);
        }

        [$job, $new] = DB::transaction(function () use ($data, $i, $file) {
            $existing = ImportJob::query()->where('institution_id', $i)->where('source_hash', $data['source_hash'])->lockForUpdate()->first();
            if ($existing !== null) {
                return [$existing, false]; // même fichier : même import, aucun nouveau dossier (T-ETU-01)
            }
            $job = ImportJob::query()->create([
                'institution_id' => $i, 'actor_id' => $this->membershipId(), 'source_file_id' => $file->id,
                'source_hash' => strtolower($data['source_hash']), 'status' => StudentImport::QUEUED,
                'summary' => ['mapping' => $data['mapping']],
            ]);
            Audit::record('import.created', 'import_job', $job->id, ['file_id' => $file->id], institutionId: $i);

            return [$job, true];
        });
        if ($new) {
            AnalyseStudentImport::dispatch($job->id)->afterCommit();
        }

        return $this->accepted(['job_id' => $job->id, 'status' => $job->fresh()->status]);
    }

    public function show(Request $request, int $institution, string $id): JsonResponse
    {
        /** @var ImportJob $job */
        $job = $this->local(ImportJob::class, $id);
        $rows = ImportRow::query()->where('institution_id', $job->institution_id)->where('job_id', $job->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->orderBy('row_number');

        return new JsonResponse([
            'job_id' => $job->id, 'status' => $job->status, 'summary' => $job->summary,
        ] + Paginator::cursor($rows, $request, fn (ImportRow $r) => [
            'row_number' => $r->row_number, 'source_ref' => $r->source_ref, 'status' => $r->status, 'errors' => $r->errors,
        ], 'rows'));
    }

    public function confirm(Request $request, int $institution, string $id): JsonResponse
    {
        $summary = DB::transaction(function () use ($id, $request) {
            /** @var ImportJob $job */
            $job = $this->local(ImportJob::class, $id, lock: true);
            if ($job->status !== StudentImport::VALIDATED) {
                throw ApiException::conflict('INVALID_STATE', 'L\'import doit être analysé et non encore confirmé.');
            }

            return StudentImport::confirm($job, $request->user()->id);
        });

        return new JsonResponse(['job_id' => (int) $id, 'status' => StudentImport::COMPLETED, 'summary' => $summary]);
    }
}
