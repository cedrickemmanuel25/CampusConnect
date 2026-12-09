<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use App\Models\OfficialDocument;
use App\Models\StoredFile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private Institution $inst;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Storage::fake('local');
        $this->inst = $this->institution();
        $this->base = "/api/v1/institutions/{$this->inst->id}";
    }

    private function codeOf(int $documentId): string
    {
        $file = StoredFile::query()->findOrFail(OfficialDocument::query()->findOrFail($documentId)->file_id);
        $pdf = Storage::disk('local')->get($file->storage_key);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertSame(hash('sha256', $pdf), OfficialDocument::query()->find($documentId)->content_hash);
        $this->assertSame(1, preg_match('/\(Code de v.rification : ([0-9A-F-]+)\)/', $pdf, $m));

        return $m[1];
    }

    public function test_template_issue_verify_revoke_and_replace(): void
    {
        $a = $this->academic($this->inst);
        $registrar = $this->user();
        $this->member($registrar, $this->inst, 'registrar');
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $studentUser = $this->user();
        $student = $this->studentRecord($this->inst, $this->member($studentUser, $this->inst, 'student'), 'MAT-DOC-1');
        $enrollment = $this->enroll($student, $a);
        $otherUser = $this->user();
        $this->enroll($this->studentRecord($this->inst, $this->member($otherUser, $this->inst, 'student')), $a);

        // F-DOC-01 : modèle en brouillon, contrôles RG-32 et champs autorisés.
        $this->webLogin($registrar, 'local', 'registrar');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $fileId = $this->web()->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('modele.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertCreated()->json('file_id');
        $template = ['type' => 'certificate', 'template_file_id' => $fileId, 'required_source' => 'enrollment',
            'fields' => ['student_name', 'matricule', 'class', 'academic_year'], 'validity_policy' => ['mode' => 'enrollment_end']];
        $this->web()->postJson("{$this->base}/document-templates", ['required_source' => 'jury_decision'] + $template)
            ->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_TYPE_MISMATCH');
        $this->web()->postJson("{$this->base}/document-templates", ['fields' => ['student_name', 'average']] + $template)
            ->assertUnprocessable()->assertJsonPath('error.code', 'FIELD_NOT_ALLOWED');
        $t1 = $this->web()->postJson("{$this->base}/document-templates", $template)->assertCreated()
            ->assertJsonPath('status', 'draft')->assertJsonPath('revision', 1)->json('template_id');

        $issue = ['enrollment_id' => $enrollment->id, 'template_id' => $t1, 'source_type' => 'enrollment', 'source_id' => $enrollment->id];
        $this->web()->postJson("{$this->base}/official-documents", $issue)->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_NOT_APPROVED');
        $this->web()->postJson("{$this->base}/document-templates/{$t1}/approve", ['revision' => 1, 'decision' => 'approve'])->assertForbidden();

        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->postJson("{$this->base}/document-templates/{$t1}/approve", ['revision' => 1, 'decision' => 'approve'])
            ->assertOk()->assertJsonPath('status', 'approved');

        // F-DOC-02 / T-DOC-02 : deux reprises → un seul document actif.
        $this->webLogin($registrar, 'local', 'registrar');
        $this->web()->postJson("{$this->base}/official-documents", ['source_id' => $enrollment->id + 999] + $issue)
            ->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_MISMATCH');
        $doc = $this->web()->withHeaders(['Idempotency-Key' => 'doc-issue-0001'])->postJson("{$this->base}/official-documents", $issue)
            ->assertCreated()->assertJsonPath('status', 'issued')->json();
        $this->assertMatchesRegularExpression('/^DOC-\d{4}-[A-Z0-9]{10}$/', $doc['reference']);
        $this->web()->withHeaders(['Idempotency-Key' => 'doc-issue-0002'])->postJson("{$this->base}/official-documents", $issue)
            ->assertOk()->assertJsonPath('document_id', $doc['document_id']);
        $this->assertSame(1, OfficialDocument::query()->where('enrollment_id', $enrollment->id)->count());
        $this->assertSame(1, DB::table('outbox_events')->where('event_key', "document.{$doc['document_id']}.issued")->count());
        $code = $this->codeOf($doc['document_id']);
        $stored = OfficialDocument::query()->find($doc['document_id']);
        $this->assertNotSame(str_replace('-', '', $code), $stored->verification_hash);
        $this->assertSame(hash('sha256', str_replace('-', '', $code)), $stored->verification_hash);

        // T-DOC-01 : un nouveau modèle approuvé ne change pas le document émis.
        $t2 = $this->web()->postJson("{$this->base}/document-templates", ['fields' => ['student_name']] + $template)->assertCreated()
            ->assertJsonPath('revision', 2)->json('template_id');
        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->postJson("{$this->base}/document-templates/{$t2}/approve", ['revision' => 2, 'decision' => 'approve'])->assertOk();
        $this->assertSame('superseded', DB::table('document_templates')->where('id', $t1)->value('status'));
        $fresh = OfficialDocument::query()->find($doc['document_id']);
        $this->assertSame($t1, $fresh->template_id);
        $this->assertSame(1, $fresh->source_snapshot['template']['revision']);
        $this->assertSame('MAT-DOC-1', $fresh->source_snapshot['data']['matricule']);

        // F-DOC-03 / T-DOC-03 : vérification publique minimale, réponse neutre sinon.
        $this->resetAuth();
        $valid = $this->postJson('/api/v1/public/document-verifications', ['verification_code' => mb_strtolower($code)])->assertOk()
            ->assertJsonPath('minimal_status', 'valid')->assertJsonPath('type', 'certificate')->assertJsonPath('issuer', $this->inst->name)->json();
        $this->assertSame(['minimal_status', 'type', 'type_label', 'issuer', 'issued_at', 'expires_at'], array_keys($valid));
        $this->assertSame('2027-07-31', $valid['expires_at']);
        $raw = json_encode($valid);
        $this->assertStringNotContainsString('MAT-DOC-1', $raw);
        $this->assertStringNotContainsString($doc['reference'], $raw);
        foreach ([$doc['reference'], str_repeat('A', 40), ''] as $guess) {
            $this->postJson('/api/v1/public/document-verifications', ['verification_code' => $guess === '' ? 'x' : $guess])
                ->assertOk()->assertExactJson(['minimal_status' => 'unknown']);
        }

        // Coffre étudiant et téléchargement temporaire ; un autre étudiant n'y accède pas.
        $token = $this->nativeLogin($studentUser);
        $this->native($token)->getJson("{$this->base}/me/official-documents")->assertOk()
            ->assertJsonCount(1, 'documents')->assertJsonPath('documents.0.reference', $doc['reference'])
            ->assertJsonMissingPath('documents.0.content_hash');
        $url = $this->native($token)->postJson("{$this->base}/official-documents/{$doc['document_id']}/download")->assertOk()->json('url');
        $this->assertStringContainsString('signature=', $url);
        $other = $this->nativeLogin($otherUser);
        $this->native($other)->postJson("{$this->base}/official-documents/{$doc['document_id']}/download")->assertNotFound();
        $this->native($other)->getJson("{$this->base}/me/official-documents")->assertOk()->assertJsonCount(0, 'documents');

        // F-DOC-04 / T-DOC-04 : révocation + remplacement lié ; ancien code révoqué, nouveau valide.
        $this->webLogin($registrar, 'local', 'registrar');
        $this->web()->postJson("{$this->base}/official-documents/{$doc['document_id']}/revoke", ['reason' => 'Erreur de classe', 'revision' => 9])
            ->assertStatus(409);
        $revoked = $this->web()->postJson("{$this->base}/official-documents/{$doc['document_id']}/revoke",
            ['reason' => 'Erreur de classe', 'revision' => 1, 'replacement_source_id' => $enrollment->id])
            ->assertOk()->assertJsonPath('status', 'revoked')->json();
        $this->assertNotNull($revoked['replacement_id']);
        $replacement = OfficialDocument::query()->find($revoked['replacement_id']);
        $this->assertSame($doc['document_id'], $replacement->replaces_id);
        $this->assertSame($t2, $replacement->template_id);
        $this->web()->postJson("{$this->base}/official-documents/{$doc['document_id']}/revoke", ['reason' => 'Encore', 'revision' => 2])
            ->assertStatus(409)->assertJsonPath('error.code', 'DOCUMENT_NOT_ACTIVE');
        $this->assertSame(['issued', 'revoked'], DB::table('document_events')->where('document_id', $doc['document_id'])->orderBy('id')->pluck('status')->all());
        $this->web()->getJson("{$this->base}/official-documents?status=issued")->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.replaces_id', $doc['document_id']);

        $this->resetAuth();
        $this->postJson('/api/v1/public/document-verifications', ['verification_code' => $code])->assertOk()
            ->assertExactJson(['minimal_status' => 'revoked', 'type' => 'certificate', 'type_label' => 'Certificat de scolarité',
                'issuer' => $this->inst->name, 'issued_at' => null, 'expires_at' => null]);
        $this->postJson('/api/v1/public/document-verifications', ['verification_code' => $this->codeOf($replacement->id)])
            ->assertOk()->assertJsonPath('minimal_status', 'valid');
    }

    public function test_sources_follow_rg32(): void
    {
        $a = $this->academic($this->inst);
        $registrar = $this->user();
        $this->member($registrar, $this->inst, 'registrar');
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $enrollment = $this->enroll($this->studentRecord($this->inst, $this->member($this->user(), $this->inst, 'student')), $a);

        $this->webLogin($registrar, 'local', 'registrar');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $fileId = $this->web()->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('m.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $ids = [];
        foreach (['success_attestation' => 'jury_decision', 'transcript' => 'result_publication', 'internship_attestation' => 'internship_proof'] as $type => $source) {
            $ids[$type] = $this->web()->postJson("{$this->base}/document-templates", ['type' => $type, 'template_file_id' => $fileId,
                'required_source' => $source, 'fields' => ['student_name'], 'validity_policy' => ['mode' => 'months', 'months' => 6]])->assertCreated()->json('template_id');
        }
        $this->web()->postJson("{$this->base}/document-templates", ['type' => 'card', 'template_file_id' => $fileId,
            'required_source' => 'enrollment', 'fields' => ['student_name'], 'validity_policy' => ['mode' => 'months', 'months' => 0]])
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->webLogin($admin, 'local', 'institution_admin');
        foreach ($ids as $id) {
            $this->web()->postJson("{$this->base}/document-templates/{$id}/approve", ['revision' => 1, 'decision' => 'approve'])->assertOk();
        }
        $this->webLogin($registrar, 'local', 'registrar');
        $this->web()->postJson("{$this->base}/official-documents", ['enrollment_id' => $enrollment->id, 'template_id' => $ids['success_attestation'],
            'source_type' => 'enrollment', 'source_id' => $enrollment->id])->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_TYPE_MISMATCH');
        // Aucune décision de jury publiée, aucun résultat publié : pas d'émission.
        $this->web()->postJson("{$this->base}/official-documents", ['enrollment_id' => $enrollment->id, 'template_id' => $ids['success_attestation'],
            'source_type' => 'jury_decision', 'source_id' => 1])->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_MISMATCH');
        $this->web()->postJson("{$this->base}/official-documents", ['enrollment_id' => $enrollment->id, 'template_id' => $ids['transcript'],
            'source_type' => 'result_publication', 'source_id' => 1])->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_MISMATCH');
        $this->web()->postJson("{$this->base}/official-documents", ['enrollment_id' => $enrollment->id, 'template_id' => $ids['internship_attestation'],
            'source_type' => 'internship_proof', 'source_id' => 1])->assertUnprocessable()->assertJsonPath('error.code', 'SOURCE_UNAVAILABLE');
        $this->assertSame(0, OfficialDocument::query()->where('institution_id', $this->inst->id)->count());
    }
}
