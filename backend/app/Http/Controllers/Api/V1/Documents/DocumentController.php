<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Access\LocalScope;
use App\Domain\Audit\Audit;
use App\Domain\Documents\BasicPdf;
use App\Domain\Documents\DocumentSources;
use App\Domain\Files\FileStore;
use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\Recipients;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Files\FileController;
use App\Models\ClassGroup;
use App\Models\DocumentEvent;
use App\Models\DocumentTemplate;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\OfficialDocument;
use App\Models\ServiceRequest;
use App\Models\StoredFile;
use App\Support\Api\ApiException;
use App\Support\Api\Paginator;
use App\Support\Api\Revision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * DOC — documents officiels (F-DOC-01 à 04, RG-32 à RG-35).
 *  - Modèle : une ligne par révision et par type ; draft → approved (l'ancien devient superseded) ou rejected.
 *  - Émission : éligibilité selon la source (RG-32), données figées, PDF privé + empreinte, référence
 *    et secret de vérification (seule son empreinte SHA-256 est conservée), un seul document actif
 *    par émission (T-DOC-02).
 *  - Révocation : le code public devient invalide, l'historique reste ; remplacement lié (replaces_id).
 *  - Vérification publique : réponse neutre, ni nom, ni note, ni matricule, ni fichier (F-DOC-03).
 */
class DocumentController extends ApiController
{
    public const LABELS = [
        'certificate' => 'Certificat de scolarité',
        'transcript' => 'Relevé de notes',
        'success_attestation' => 'Attestation de réussite',
        'convocation' => 'Convocation',
        'card' => 'Carte numérique d’étudiant',
        'internship_attestation' => 'Attestation de stage',
    ];

    private const FIELD_LABELS = [
        'student_name' => 'Nom', 'matricule' => 'Matricule', 'program' => 'Filière', 'class' => 'Classe',
        'academic_year' => 'Année académique', 'starts_on' => 'Début d’inscription', 'ends_on' => 'Fin d’inscription',
        'semester' => 'Semestre', 'subjects' => 'Matières', 'average' => 'Moyenne', 'credits_acquired' => 'Crédits acquis',
        'credits_total' => 'Crédits', 'published_at' => 'Publié le', 'session_code' => 'Session', 'decision_code' => 'Décision',
        'assessment_title' => 'Épreuve', 'subject' => 'Matière', 'opens_at' => 'Date', 'duration_minutes' => 'Durée (min)',
    ];

    /* ---------------------------------------------------------------- modèles (F-DOC-01) */

    public function templates(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['nullable', Rule::in(array_keys(DocumentSources::TYPES))],
            'status' => ['nullable', Rule::in(['draft', 'approved', 'rejected', 'superseded'])],
        ]);
        $query = $this->localQuery(DocumentTemplate::class)
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));

        return new JsonResponse(Paginator::cursor($query, $request, fn (DocumentTemplate $t) => $this->templateView($t)));
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DocumentSources::TYPES))],
            'template_file_id' => ['required', 'integer'],
            'required_source' => ['required', 'string', 'max:32'],
            'fields' => ['required', 'array', 'min:1', 'max:30'],
            'fields.*' => ['string', 'distinct'],
            'validity_policy' => ['required', 'array'],
        ]);
        $source = DocumentSources::TYPES[$data['type']];
        if ($data['required_source'] !== $source) {
            throw ApiException::rule('SOURCE_TYPE_MISMATCH', 'Source incompatible avec ce type de document (RG-32).', ['required_source' => ["Source attendue : {$source}."]]);
        }
        $unknown = array_values(array_diff($data['fields'], DocumentSources::FIELDS[$source]));
        if ($unknown !== []) {
            throw ApiException::rule('FIELD_NOT_ALLOWED', 'Champs non autorisés pour cette source.', ['fields' => ['Non autorisés : '.implode(', ', $unknown).'.']]);
        }
        if (($errors = DocumentSources::validatePolicy($data['validity_policy'])) !== []) {
            throw ApiException::rule('VALIDATION_FAILED', 'Politique de validité invalide.', ['validity_policy' => $errors]);
        }
        FileStore::assertOwned($data['template_file_id'], (int) $request->user()->id, $this->institutionId(), 'template_file_id');

        $template = DB::transaction(function () use ($data, $source) {
            $revision = (int) $this->localQuery(DocumentTemplate::class)->where('type', $data['type'])->lockForUpdate()->max('revision') + 1;
            $template = DocumentTemplate::query()->create([
                'institution_id' => $this->institutionId(), 'type' => $data['type'], 'template_file_id' => $data['template_file_id'],
                'required_source' => $source, 'fields' => array_values($data['fields']), 'validity_policy' => $data['validity_policy'],
                'status' => 'draft', 'revision' => $revision,
            ]);
            Audit::record('document_template.created', 'document_template', $template->id, ['type' => $template->type, 'revision' => $revision],
                institutionId: $template->institution_id);

            return $template;
        });

        return $this->created(['template_id' => $template->id, 'status' => $template->status, 'revision' => $template->revision]);
    }

    public function approveTemplate(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'decision' => ['required', Rule::in(['approve', 'reject'])],
        ]);

        $template = DB::transaction(function () use ($data, $id) {
            /** @var DocumentTemplate $template */
            $template = $this->local(DocumentTemplate::class, $id, lock: true);
            Revision::check($template, $data['revision']);
            if ($template->status !== 'draft') {
                throw ApiException::conflict('TEMPLATE_NOT_DRAFT', 'Ce modèle a déjà été examiné.');
            }
            if ($data['decision'] === 'approve') {
                // Une seule révision approuvée par type ; les documents déjà émis gardent leur modèle (T-DOC-01).
                $this->localQuery(DocumentTemplate::class)->where('type', $template->type)->where('status', 'approved')
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
            }
            $template->status = $data['decision'] === 'approve' ? 'approved' : 'rejected';
            $template->approved_by = $this->membershipId();
            $template->save();
            Audit::record("document_template.{$template->status}", 'document_template', $template->id,
                ['type' => $template->type, 'revision' => $template->revision], institutionId: $template->institution_id);

            return $template;
        });

        return new JsonResponse(['template_id' => $template->id, 'status' => $template->status, 'revision' => $template->revision]);
    }

    /* ---------------------------------------------------------------- émission (F-DOC-02) */

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enrollment_id' => ['required', 'integer'],
            'template_id' => ['required', 'integer'],
            'source_type' => ['required', 'string', 'max:32'],
            'source_id' => ['required', 'integer'],
            'service_request_id' => ['nullable', 'integer'],
        ]);

        [$document, $existing] = DB::transaction(function () use ($data, $request) {
            /** @var Enrollment $enrollment */
            $enrollment = $this->local(Enrollment::class, $data['enrollment_id'], lock: true);
            /** @var DocumentTemplate $template */
            $template = $this->local(DocumentTemplate::class, $data['template_id']);
            if ($template->status !== 'approved') {
                throw ApiException::rule('TEMPLATE_NOT_APPROVED', 'Le modèle doit être approuvé et en vigueur.', ['template_id' => ['Modèle non approuvé.']]);
            }

            // T-DOC-02 : une reprise renvoie l'émission active existante, sans second document.
            $active = $this->activeFor($enrollment->id, $template->type, $data['source_type'], $data['source_id']);
            if ($active !== null) {
                return [$active, true];
            }
            $this->checkServiceRequest($data['service_request_id'] ?? null, $enrollment);

            return [$this->issue($enrollment, $template, $data['source_type'], $data['source_id'], $data['service_request_id'] ?? null, null, $request), false];
        });

        $body = ['document_id' => $document->id, 'reference' => $document->reference, 'status' => $document->status];

        return $existing ? new JsonResponse($body) : $this->created($body);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['issued', 'revoked'])],
            'type' => ['nullable', Rule::in(array_keys(DocumentSources::TYPES))],
            'enrollment_id' => ['nullable', 'integer'],
        ]);
        $query = $this->localQuery(OfficialDocument::class)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('enrollment_id'), fn ($q, $e) => $q->where('enrollment_id', $e))
            ->when($request->query('type'), fn ($q, $t) => $q->whereIn('template_id', $this->localQuery(DocumentTemplate::class)->where('type', $t)->select('id')));

        return new JsonResponse(Paginator::cursor($query, $request, fn (OfficialDocument $d) => $this->documentView($d, true)));
    }

    public function mine(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', Rule::in(array_keys(DocumentSources::TYPES))], 'year_id' => ['nullable', 'integer']]);
        $student = LocalScope::student($this->context()) ?? throw ApiException::notFound();
        $enrollments = Enrollment::query()->where('institution_id', $student->institution_id)->where('student_id', $student->id)
            ->when($request->query('year_id'), fn ($q, $y) => $q->whereIn('class_id', ClassGroup::query()->where('institution_id', $student->institution_id)->where('year_id', $y)->select('id')))
            ->select('id');
        $query = $this->localQuery(OfficialDocument::class)->whereIn('enrollment_id', $enrollments)
            ->when($request->query('type'), fn ($q, $t) => $q->whereIn('template_id', $this->localQuery(DocumentTemplate::class)->where('type', $t)->select('id')));

        return new JsonResponse(Paginator::cursor($query, $request, fn (OfficialDocument $d) => $this->documentView($d, false), 'documents'));
    }

    public function download(int $institution, string $id): JsonResponse
    {
        /** @var OfficialDocument $document */
        $document = $this->local(OfficialDocument::class, $id);
        $student = LocalScope::student($this->context());
        $holder = $student !== null && Enrollment::query()->where('institution_id', $document->institution_id)
            ->whereKey($document->enrollment_id)->where('student_id', $student->id)->exists();
        if (! $holder && ! $this->context()->can('document.issue')) {
            throw ApiException::notFound();
        }
        $file = $document->file_id ? StoredFile::query()->find($document->file_id) : null;
        if ($file === null) {
            throw ApiException::notFound();
        }
        Audit::record('official_document.downloaded', 'official_document', $document->id, [], institutionId: $document->institution_id);

        return new JsonResponse(FileController::temporaryUrl($file));
    }

    /* ---------------------------------------------------------------- révocation (F-DOC-04) */

    public function revoke(Request $request, int $institution, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'revision' => ['required', 'integer'],
            'replacement_source_id' => ['nullable', 'integer'],
        ]);

        [$document, $replacement] = DB::transaction(function () use ($data, $id, $request) {
            /** @var OfficialDocument $document */
            $document = $this->local(OfficialDocument::class, $id, lock: true);
            Revision::check($document, $data['revision']);
            if ($document->status !== 'issued') {
                throw ApiException::conflict('DOCUMENT_NOT_ACTIVE', 'Seul un document actif peut être révoqué.');
            }
            $document->status = 'revoked';
            Revision::bump($document);
            $document->save();
            $this->event($document, 'revoked', $data['reason']);
            Audit::record('official_document.revoked', 'official_document', $document->id, ['reason' => $data['reason']],
                institutionId: $document->institution_id);

            $replacement = null;
            if (isset($data['replacement_source_id'])) {
                if (! $this->context()->can('document.issue')) {
                    throw ApiException::forbidden('Le remplacement exige le droit d’émission.');
                }
                $type = DocumentTemplate::query()->whereKey($document->template_id)->value('type');
                $template = $this->localQuery(DocumentTemplate::class)->where('type', $type)->where('status', 'approved')->first()
                    ?? throw ApiException::rule('TEMPLATE_NOT_APPROVED', 'Aucun modèle approuvé pour ce type.');
                /** @var Enrollment $enrollment */
                $enrollment = $this->local(Enrollment::class, $document->enrollment_id, lock: true);
                $replacement = $this->issue($enrollment, $template, $document->source_type, $data['replacement_source_id'],
                    $document->service_request_id, $document, $request);
            } else {
                Outbox::emit('document.revoked', "document.{$document->id}.revoked", Recipients::enrollmentUsers($document->institution_id, [$document->enrollment_id]),
                    'official_document', $document->id, $document->institution_id);
            }

            return [$document, $replacement];
        });

        return new JsonResponse(['document_id' => $document->id, 'status' => $document->status, 'replacement_id' => $replacement?->id]);
    }

    /* ---------------------------------------------------------------- vérification publique (F-DOC-03) */

    public function verify(Request $request): JsonResponse
    {
        $request->validate(['verification_code' => ['required', 'string', 'max:100']]);
        $code = mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('verification_code')) ?? '');
        $document = strlen($code) === 40 ? OfficialDocument::query()->where('verification_hash', hash('sha256', $code))->first() : null;
        $institution = $document ? Institution::query()->whereKey($document->institution_id)->where('status', 'active')->first() : null;

        // Réponse neutre : même forme, aucun indice sur l'existence d'une référence (T-DOC-03).
        if ($document === null || $institution === null) {
            return new JsonResponse(['minimal_status' => 'unknown']);
        }
        $type = DocumentTemplate::query()->whereKey($document->template_id)->value('type');
        $status = match (true) {
            $document->status === 'revoked' => 'revoked',
            $document->expires_at !== null && $document->expires_at->isPast() => 'expired',
            default => 'valid',
        };

        return new JsonResponse([
            'minimal_status' => $status,
            'type' => $type,
            'type_label' => self::LABELS[$type] ?? $type,
            'issuer' => $institution->name,
            'issued_at' => $status === 'revoked' ? null : $document->issued_at?->format('Y-m-d'),
            'expires_at' => $status === 'revoked' ? null : $document->expires_at?->format('Y-m-d'),
        ]);
    }

    /* ---------------------------------------------------------------- interne */

    private function issue(Enrollment $enrollment, DocumentTemplate $template, string $sourceType, int $sourceId,
        ?int $serviceRequestId, ?OfficialDocument $replaces, Request $request): OfficialDocument
    {
        $resolved = DocumentSources::resolve($template, $enrollment, $sourceType, $sourceId);
        $i = $enrollment->institution_id;
        $reference = $this->reference($i);
        $secret = mb_strtoupper(bin2hex(random_bytes(20)));
        $institution = Institution::query()->findOrFail($i);

        $pdf = BasicPdf::render(self::LABELS[$template->type], $this->lines($template, $resolved['snapshot']['data'], $institution->name, $reference, $secret, $resolved['expires_at']?->format('Y-m-d')));
        $key = "i{$i}/documents/".now()->format('Y/m').'/'.Str::uuid()->toString();
        Storage::disk(config('campus.files.disk'))->put($key, $pdf);
        $file = StoredFile::query()->create([
            'institution_id' => $i, 'owner_user_id' => (int) $request->user()->id, 'storage_key' => $key,
            'original_name' => "{$reference}.pdf", 'mime' => 'application/pdf', 'size_bytes' => strlen($pdf), 'scan_status' => FileStore::CLEAN,
        ]);

        $document = OfficialDocument::query()->create([
            'institution_id' => $i, 'enrollment_id' => $enrollment->id, 'template_id' => $template->id,
            'service_request_id' => $serviceRequestId, 'source_type' => $resolved['source_type'], 'source_id' => $resolved['source_id'],
            'source_snapshot' => $resolved['snapshot'], 'file_id' => $file->id, 'reference' => $reference,
            'verification_hash' => hash('sha256', $secret), 'content_hash' => hash('sha256', $pdf), 'issuer_id' => $this->membershipId(),
            'status' => 'issued', 'issued_at' => now(), 'expires_at' => $resolved['expires_at'], 'replaces_id' => $replaces?->id, 'revision' => 1,
        ]);
        $this->event($document, 'issued', $replaces ? "Remplace {$replaces->reference}" : null);
        Audit::record('official_document.issued', 'official_document', $document->id,
            ['reference' => $reference, 'template_id' => $template->id, 'template_revision' => $template->revision, 'source' => $resolved['snapshot']['source'],
                'content_hash' => $document->content_hash, 'replaces_id' => $replaces?->id], institutionId: $i);
        Outbox::emit($replaces ? 'document.replaced' : 'document.issued', "document.{$document->id}.issued",
            Recipients::enrollmentUsers($i, [$enrollment->id]), 'official_document', $document->id, $i);

        return $document;
    }

    /** @return list<string> */
    private function lines(DocumentTemplate $template, array $data, string $issuer, string $reference, string $secret, ?string $expires): array
    {
        $lines = ["Établissement : {$issuer}", "Référence : {$reference}", ''];
        foreach ($template->fields as $field) {
            $value = $data[$field] ?? null;
            if ($field === 'subjects') {
                $lines[] = self::FIELD_LABELS[$field].' :';
                foreach ((array) $value as $s) {
                    $lines[] = '  - '.($s['name'] ?? '?').' : '.($s['value'] ?? '—');
                }

                continue;
            }
            $lines[] = (self::FIELD_LABELS[$field] ?? $field).' : '.($value ?? '—');
        }
        $lines[] = '';
        $lines[] = 'Émis le : '.now()->format('Y-m-d').($expires ? " — valable jusqu’au {$expires}" : '');
        $lines[] = 'Code de vérification : '.implode('-', str_split($secret, 4));
        $lines[] = 'Ce code prouve le statut du document ; ce n’est pas une signature électronique qualifiée.';

        return $lines;
    }

    private function activeFor(int $enrollmentId, string $type, string $sourceType, int $sourceId): ?OfficialDocument
    {
        return $this->localQuery(OfficialDocument::class)->where('enrollment_id', $enrollmentId)->where('status', 'issued')
            ->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereIn('template_id', $this->localQuery(DocumentTemplate::class)->where('type', $type)->select('id'))->first();
    }

    /** Demande liée : approuvée et déposée par le titulaire de l'inscription (F-DOC-02, préconditions). */
    private function checkServiceRequest(?int $id, Enrollment $enrollment): void
    {
        if ($id === null) {
            return;
        }
        $request = ServiceRequest::query()->where('institution_id', $enrollment->institution_id)->find($id);
        $holder = Membership::query()->whereKey($request?->requester_id)
            ->whereIn('id', DB::table('students')->where('id', $enrollment->student_id)->select('membership_id'))->exists();
        if ($request === null || ! $holder || $request->status !== 'approved') {
            throw ApiException::rule('REQUEST_NOT_APPROVED', 'La demande liée doit être approuvée et émaner du titulaire.', ['service_request_id' => ['Demande invalide.']]);
        }
    }

    private function reference(int $institutionId): string
    {
        do {
            $reference = 'DOC-'.now()->format('Y').'-'.mb_strtoupper(Str::random(10));
        } while ($this->localQuery(OfficialDocument::class)->where('reference', $reference)->exists());

        return $reference;
    }

    private function event(OfficialDocument $document, string $status, ?string $reason): void
    {
        DocumentEvent::query()->create([
            'institution_id' => $document->institution_id, 'document_id' => $document->id,
            'actor_id' => $this->membershipId(), 'status' => $status, 'reason' => $reason,
        ]);
    }

    private function templateView(DocumentTemplate $t): array
    {
        return ['id' => $t->id, 'type' => $t->type, 'template_file_id' => $t->template_file_id, 'required_source' => $t->required_source,
            'fields' => $t->fields, 'validity_policy' => $t->validity_policy, 'status' => $t->status, 'revision' => $t->revision,
            'approved_by' => $t->approved_by, 'created_at' => $t->created_at];
    }

    private function documentView(OfficialDocument $d, bool $issuerView): array
    {
        $view = ['id' => $d->id, 'type' => DocumentTemplate::query()->whereKey($d->template_id)->value('type'), 'reference' => $d->reference,
            'status' => $d->status, 'issued_at' => $d->issued_at, 'expires_at' => $d->expires_at, 'replaces_id' => $d->replaces_id,
            'replaced_by_id' => OfficialDocument::query()->where('institution_id', $d->institution_id)->where('replaces_id', $d->id)->value('id'),
            'revision' => $d->revision];
        if ($issuerView) {
            $view += ['enrollment_id' => $d->enrollment_id, 'template_id' => $d->template_id, 'source_type' => $d->source_type,
                'source_id' => $d->source_id, 'service_request_id' => $d->service_request_id, 'content_hash' => $d->content_hash, 'issuer_id' => $d->issuer_id];
        }

        return $view;
    }
}
