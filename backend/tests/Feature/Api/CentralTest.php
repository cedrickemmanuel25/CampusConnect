<?php

namespace Tests\Feature\Api;

use App\Models\ImportJob;
use App\Models\Institution;
use App\Models\Role;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class CentralTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private Institution $inst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Storage::fake('local');
        $this->inst = $this->institution();
    }

    private function centralUser(string $role): User
    {
        $user = $this->user();
        $this->central($user, $role);

        return $user;
    }

    public function test_plans_contracts_and_entitlements(): void
    {
        $a = $this->academic($this->inst);
        $this->enroll($this->studentRecord($this->inst, $this->member($this->user(), $this->inst, 'student')), $a);
        $sellerA = $this->centralUser('central_commercial');
        $sellerB = $this->centralUser('central_commercial');

        // F-CEN-01 : tarif en brouillon jusqu'à approbation distincte.
        $this->webLogin($sellerA, 'central', 'central_commercial');
        $plan = $this->web()->postJson('/api/v1/central/commercial-plans', ['code' => 'STD', 'name' => 'Standard',
            'pricing_data' => ['per_seat_xof' => 1000], 'modules' => ['DOC', 'DEM']])->assertCreated()->assertJsonPath('status', 'draft')->json('plan_id');
        $contract = ['institution_id' => $this->inst->id, 'plan_id' => $plan, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'seats' => 500, 'amount_xof' => 500000];
        $this->web()->postJson('/api/v1/central/contracts', $contract)->assertUnprocessable()->assertJsonPath('error.code', 'PLAN_NOT_APPROVED');
        $this->web()->patchJson("/api/v1/central/commercial-plans/{$plan}", ['status' => 'approved', 'revision' => 1])
            ->assertForbidden()->assertJsonPath('error.code', 'DISTINCT_APPROVER_REQUIRED');
        // T-CEN-07 : le commercial ne publie pas de contenu et ne lit pas les demandes de confidentialité.
        $this->web()->putJson('/api/v1/central/public-content/faq', ['action' => 'save_draft', 'locale' => 'fr', 'body' => ['q' => 'a'], 'audience' => 'public', 'revision' => 0])->assertForbidden();
        $this->web()->getJson('/api/v1/central/privacy-requests')->assertForbidden();

        $this->webLogin($sellerB, 'central', 'central_commercial');
        $this->web()->patchJson("/api/v1/central/commercial-plans/{$plan}", ['status' => 'approved', 'revision' => 1])->assertOk();
        $contractId = $this->web()->postJson('/api/v1/central/contracts', $contract)->assertCreated()->assertJsonPath('status', 'draft')->json('contract_id');
        $this->web()->patchJson("/api/v1/central/contracts/{$contractId}", ['status' => 'active', 'reason' => 'Signé', 'revision' => 1])
            ->assertUnprocessable()->assertJsonPath('error.code', 'SIGNED_CONTRACT_REQUIRED');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $fileId = $this->web()->post('/api/v1/me/files', ['file' => UploadedFile::fake()->createWithContent('contrat.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $this->web()->patchJson("/api/v1/central/contracts/{$contractId}", ['status' => 'active', 'reason' => 'Signé', 'revision' => 1, 'contract_file_id' => $fileId])
            ->assertOk()->assertJsonPath('revision', 2);
        $students = DB::table('students')->where('institution_id', $this->inst->id)->count();
        $this->web()->patchJson("/api/v1/central/contracts/{$contractId}", ['status' => 'expired', 'reason' => 'Échéance', 'revision' => 2])->assertOk();
        $this->assertSame($students, DB::table('students')->where('institution_id', $this->inst->id)->count()); // T-CEN-01
        $this->web()->getJson("/api/v1/central/contracts?institution_id={$this->inst->id}")->assertOk()->assertJsonPath('contracts.0.status', 'expired');

        // F-CEN-02 / T-CEN-02 : module désactivé → API refusée même par lien direct.
        $registrar = $this->user();
        $this->member($registrar, $this->inst, 'registrar');
        $localAdmin = $this->user();
        $this->member($localAdmin, $this->inst, 'institution_admin');
        $admin = $this->centralUser('central_admin');
        $this->webLogin($admin, 'central', 'central_admin');
        $url = "/api/v1/central/institutions/{$this->inst->id}/entitlements";
        $this->web()->getJson($url)->assertOk()->assertJsonPath('revision', 0)->assertJsonPath('usage.active_members', 3);
        $this->web()->putJson($url, ['modules' => [['code' => 'DOC', 'enabled' => false]], 'effective_at' => now()->subSecond()->toIso8601String(), 'revision' => 0])
            ->assertOk()->assertJsonPath('revision', 1);
        $this->web()->putJson($url, ['modules' => [['code' => 'DOC', 'enabled' => true]], 'effective_at' => now()->toIso8601String(), 'revision' => 0])->assertStatus(409);
        $this->assertSame(1, DB::table('outbox_events')->where('kind', 'entitlements.limited')->count());

        $this->webLogin($registrar, 'local', 'registrar');
        $base = "/api/v1/institutions/{$this->inst->id}";
        $this->web()->getJson("{$base}/document-templates")->assertForbidden()->assertJsonPath('error.code', 'MODULE_DISABLED');
        $this->web()->getJson("{$base}/service-types")->assertOk();
        $this->webLogin($localAdmin, 'local', 'institution_admin');
        $this->web()->getJson("{$base}/entitlements")->assertOk()->assertJsonPath('entitlements.9.module_code', 'DOC')->assertJsonPath('entitlements.9.enabled', false);

        $this->webLogin($admin, 'central', 'central_admin');
        $this->web()->putJson($url, ['modules' => [['code' => 'DOC', 'enabled' => true]], 'storage_limit_bytes' => 10,
            'effective_at' => now()->subSecond()->toIso8601String(), 'revision' => 1])->assertOk()->assertJsonPath('revision', 2);
        $this->webLogin($registrar, 'local', 'registrar');
        $this->web()->getJson("{$base}/document-templates")->assertOk();
        // Quota atteint : nouveau dépôt bloqué.
        $this->web()->post("{$base}/files", ['file' => UploadedFile::fake()->createWithContent('m.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'STORAGE_LIMIT_REACHED');
    }

    public function test_operations_content_imports_privacy(): void
    {
        $ops = $this->centralUser('central_ops');
        $this->webLogin($ops, 'central', 'central_ops');

        // T-CEN-03 : incidents de file et de stockage distincts, sans données académiques.
        $queue = $this->web()->postJson('/api/v1/central/operations/incidents', ['service' => 'queue', 'severity' => 'high', 'summary' => 'File bloquée'])
            ->assertCreated()->json('incident_id');
        $this->web()->postJson('/api/v1/central/operations/incidents', ['service' => 'storage', 'severity' => 'medium', 'summary' => 'Disque à 90 %',
            'institution_id' => $this->inst->id])->assertCreated();
        $health = $this->web()->getJson('/api/v1/central/operations/health')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['queue', 'storage'], array_column($health['incidents'], 'service'));
        $this->assertSame('unavailable', $health['metrics']['backup']['status']);
        $this->web()->patchJson("/api/v1/central/operations/incidents/{$queue}", ['status' => 'closed', 'reason' => 'Trop tôt'])->assertStatus(409);
        $this->web()->patchJson("/api/v1/central/operations/incidents/{$queue}", ['status' => 'resolved', 'assigned_to' => $ops->id, 'reason' => 'Worker relancé, file vide'])->assertOk();
        $this->web()->patchJson("/api/v1/central/operations/incidents/{$queue}", ['status' => 'closed', 'reason' => 'Stable 24 h'])->assertOk()->assertJsonPath('status', 'closed');

        // T-CEN-05 : relancer un import terminé ne crée aucun doublon ; un échec repart en file.
        $registrar = $this->user();
        $membership = $this->member($registrar, $this->inst, 'registrar');
        $csv = "matricule;first_name;last_name\nM1;Awa;K\n";
        Storage::disk('local')->put('imports/a.csv', $csv);
        $file = StoredFile::query()->create(['institution_id' => $this->inst->id, 'owner_user_id' => $registrar->id, 'storage_key' => 'imports/a.csv',
            'original_name' => 'a.csv', 'mime' => 'text/csv', 'size_bytes' => strlen($csv), 'scan_status' => 'clean']);
        $mk = fn (string $status, string $hash) => ImportJob::query()->create(['institution_id' => $this->inst->id, 'actor_id' => $membership->id,
            'source_file_id' => $file->id, 'source_hash' => $hash, 'status' => $status, 'summary' => ['mapping' => ['matricule' => 'matricule', 'first_name' => 'first_name', 'last_name' => 'last_name']]]);
        $done = $mk('completed', str_repeat('a', 64));
        $failed = $mk('failed', str_repeat('b', 64));
        $this->web()->getJson('/api/v1/central/import-jobs')->assertOk()->assertJsonCount(2, 'job_summaries')->assertJsonMissingPath('job_summaries.0.summary');
        $this->web()->postJson("/api/v1/central/import-jobs/{$done->id}/retry", ['reason' => 'Relance', 'expected_status' => 'completed'])
            ->assertStatus(409)->assertJsonPath('error.code', 'NOT_RETRYABLE');
        $this->web()->postJson("/api/v1/central/import-jobs/{$failed->id}/retry", ['reason' => 'Relance', 'expected_status' => 'queued'])
            ->assertStatus(409)->assertJsonPath('error.code', 'STATUS_CHANGED');
        $this->web()->postJson("/api/v1/central/import-jobs/{$failed->id}/retry", ['reason' => 'Relance', 'expected_status' => 'failed'])->assertStatus(202);
        $this->assertSame(2, ImportJob::query()->where('institution_id', $this->inst->id)->count());
        $this->assertNotSame('failed', $failed->fresh()->status);

        // T-CEN-04 : un brouillon n'est jamais public ; pas de HTML.
        $com = $this->centralUser('central_communication');
        $this->webLogin($com, 'central', 'central_communication');
        $put = fn (array $body) => $this->web()->putJson('/api/v1/central/public-content/faq', $body + ['locale' => 'fr']);
        $put(['action' => 'save_draft', 'body' => ['answer' => '<script>alert(1)</script>'], 'audience' => 'public', 'revision' => 0])
            ->assertUnprocessable()->assertJsonPath('error.code', 'UNSAFE_CONTENT');
        $put(['action' => 'save_draft', 'body' => ['question' => 'Qui peut s’inscrire ?', 'answer' => 'Les établissements approuvés.'], 'audience' => 'public', 'revision' => 0])
            ->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('revision', 1);
        $this->resetAuth();
        $this->getJson('/api/v1/public/content?locale=fr&keys[]=faq')->assertOk()->assertJsonCount(0, 'published_blocks');
        $this->webLogin($com, 'central', 'central_communication');
        $put(['action' => 'publish', 'revision' => 1])->assertOk()->assertJsonPath('status', 'published');
        $this->resetAuth();
        $this->getJson('/api/v1/public/content?locale=fr&keys[]=faq')->assertOk()->assertJsonPath('published_blocks.0.body.answer', 'Les établissements approuvés.');
        $this->webLogin($com, 'central', 'central_communication');
        $put(['action' => 'withdraw', 'revision' => 1])->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->resetAuth();
        $this->getJson('/api/v1/public/content?locale=fr&keys[]=faq')->assertOk()->assertJsonCount(0, 'published_blocks');

        // T-CEN-06 : effacement instruit et motivé, aucune purge.
        $dpo = $this->centralUser('central_compliance');
        $this->webLogin($dpo, 'central', 'central_compliance');
        $req = $this->web()->postJson('/api/v1/central/privacy-requests', ['request_type' => 'erasure', 'requester_ref' => 'REF-2027-001',
            'institution_id' => $this->inst->id, 'deadline_at' => now()->addMonth()->toIso8601String()])->assertCreated()->json('request_id');
        $this->web()->postJson("/api/v1/central/privacy-requests/{$req}/decision", ['decision' => 'accept', 'reason' => 'Fondée', 'revision' => 1])
            ->assertUnprocessable()->assertJsonPath('error.code', 'EVIDENCE_REQUIRED');
        $this->web()->postJson("/api/v1/central/privacy-requests/{$req}/decision", ['decision' => 'route', 'reason' => 'Transmise au responsable', 'revision' => 1])
            ->assertOk()->assertJsonPath('status', 'routed');
        $this->web()->postJson("/api/v1/central/privacy-requests/{$req}/decision", ['decision' => 'partial', 'reason' => 'Archives légales conservées',
            'evidence_ref' => 'COURRIER-17', 'revision' => 2])->assertOk()->assertJsonPath('status', 'closed');
        $this->web()->postJson("/api/v1/central/privacy-requests/{$req}/decision", ['decision' => 'refuse', 'reason' => 'Nouvelle tentative', 'evidence_ref' => 'COURRIER-18', 'revision' => 3])
            ->assertStatus(409);
    }

    public function test_central_role_delegation_requires_distinct_approval(): void
    {
        $security = $this->centralUser('central_security');
        $approver = $this->centralUser('central_approver');
        $target = $this->user();
        $roleId = Role::query()->where('code', 'central_communication')->value('id');

        $this->webLogin($security, 'central', 'central_security');
        $this->web()->postJson('/api/v1/central/role-approvals', ['user_id' => $security->id, 'role_id' => $roleId, 'justification' => 'Besoin de publier la FAQ'])
            ->assertForbidden()->assertJsonPath('error.code', 'SELF_GRANT_FORBIDDEN');
        $ref = $this->web()->postJson('/api/v1/central/role-approvals', ['user_id' => $target->id, 'role_id' => $roleId, 'justification' => 'Remplacement congé communication'])
            ->assertCreated()->assertJsonPath('status', 'pending')->json('approval_ref');
        $assign = ['user_id' => $target->id, 'role_id' => $roleId, 'justification' => 'Remplacement congé communication', 'approval_ref' => $ref];
        $this->web()->postJson('/api/v1/central/role-assignments', $assign)->assertUnprocessable()->assertJsonPath('error.code', 'APPROVAL_REQUIRED');
        $this->web()->postJson("/api/v1/central/role-approvals/{$ref}/decision", ['decision' => 'approve', 'reason' => 'x'])->assertForbidden();

        $this->webLogin($approver, 'central', 'central_approver');
        $this->web()->postJson("/api/v1/central/role-approvals/{$ref}/decision", ['decision' => 'approve', 'reason' => 'Mandat vérifié'])->assertOk()->assertJsonPath('status', 'approved');

        $this->webLogin($security, 'central', 'central_security');
        $assignment = $this->web()->postJson('/api/v1/central/role-assignments', $assign)->assertCreated()->json('assignment_id');
        $this->web()->postJson('/api/v1/central/role-assignments', $assign)->assertUnprocessable(); // approbation consommée

        $this->webLogin($target, 'central', 'central_communication');
        $this->web()->getJson('/api/v1/central/public-content')->assertOk();

        $this->webLogin($security, 'central', 'central_security');
        $this->web()->deleteJson("/api/v1/central/role-assignments/{$assignment}", ['reason' => 'Fin du remplacement'])->assertNoContent();
        $this->webLogin($target);
        $contexts = $this->web()->getJson('/api/v1/auth/contexts')->assertOk()->json('contexts');
        $this->assertSame([], array_values(array_filter($contexts, fn ($c) => $c['scope'] === 'central')));
    }
}
