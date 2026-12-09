<?php

namespace Tests\Feature\Api;

use App\Domain\Notifications\Outbox;
use App\Models\Institution;
use App\Models\NotificationDelivery;
use App\Models\OutboxEvent;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class ServicesTest extends TestCase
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

    public function test_service_requests_are_private_to_requester_and_assigned_agent(): void
    {
        $a = $this->academic($this->inst);
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $type = $this->web()->postJson("{$this->base}/service-types", ['code' => 'ATT-SCO', 'name' => 'Attestation de scolarité',
            'requirements' => ['Pièce d\'identité']])->assertCreated()->json('service_type_id');

        $aliceUser = $this->user();
        $this->enroll($this->studentRecord($this->inst, $this->member($aliceUser, $this->inst, 'student')), $a);
        $bobUser = $this->user();
        $this->enroll($this->studentRecord($this->inst, $this->member($bobUser, $this->inst, 'student')), $a);
        $alice = $this->nativeLogin($aliceUser);
        $this->native($alice)->getJson("{$this->base}/service-types")->assertOk()->assertJsonPath('items.0.requirements.0', 'Pièce d\'identité');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $piece = $this->native($alice)->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('cni.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $payload = ['service_type_id' => $type, 'description' => 'Pour bourse', 'attachments' => [$piece]];
        $created = $this->native($alice)->withHeaders(['Idempotency-Key' => 'dem-key-00001'])->postJson("{$this->base}/service-requests", $payload)->assertCreated()->json();
        $this->assertMatchesRegularExpression('/^DEM-[A-Z0-9]{8}$/', $created['reference']);
        $this->native($alice)->withHeaders(['Idempotency-Key' => 'dem-key-00001'])->postJson("{$this->base}/service-requests", $payload)
            ->assertCreated()->assertJsonPath('reference', $created['reference']); // rejeu : une seule demande
        $this->assertSame(1, DB::table('service_requests')->where('requester_id', '>', 0)->where('institution_id', $this->inst->id)->count());
        // T-DEM-01 : un autre étudiant ne voit pas la demande.
        $bob = $this->nativeLogin($bobUser);
        $this->native($bob)->getJson("{$this->base}/service-requests/{$created['request_id']}")->assertNotFound();
        $this->native($bob)->getJson("{$this->base}/service-requests")->assertJsonCount(0, 'items');

        // Instruction : prise en charge, note interne invisible du demandeur, complément, décision.
        $agentA = $this->user();
        $agentAM = $this->member($agentA, $this->inst, 'registrar');
        $agentB = $this->user();
        $this->member($agentB, $this->inst, 'registrar');
        $this->webLogin($agentA, 'local', 'registrar');
        $rev = $this->web()->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'assigned', 'revision' => $created['revision']])
            ->assertOk()->json('revision');
        $rev = $this->web()->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'assigned', 'visibility' => 'internal',
            'reason' => 'Vérifier paiement des frais', 'revision' => $rev])->assertOk()->json('revision');
        $rev = $this->web()->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'info_requested',
            'reason' => 'Ajoutez votre carte d\'étudiant', 'revision' => $rev])->assertOk()->json('revision');
        // T-DEM-02 : un agent non affecté ne lit ni la demande ni les pièces.
        $this->webLogin($agentB, 'local', 'registrar');
        $this->web()->getJson("{$this->base}/service-requests/{$created['request_id']}")->assertNotFound();
        $this->web()->postJson("{$this->base}/files/{$piece}/access", ['resource_type' => 'service_request', 'resource_id' => $created['request_id']])->assertNotFound();

        $detail = $this->native($alice)->getJson("{$this->base}/service-requests/{$created['request_id']}")->assertOk()->json();
        $this->assertSame('info_requested', $detail['status']);
        $this->assertNotContains('internal', array_column($detail['events'], 'visibility'));
        $rev = $this->native($alice)->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'assigned',
            'reason' => 'Carte ajoutée', 'revision' => $detail['revision']])->assertOk()->json('revision');
        $this->native($alice)->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'approved', 'revision' => $rev])->assertNotFound();

        $this->webLogin($agentA, 'local', 'registrar');
        $result = $this->web()->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('attestation.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $this->web()->postJson("{$this->base}/service-requests/{$created['request_id']}/transitions", ['status' => 'approved', 'result_file_id' => $result, 'revision' => $rev])
            ->assertOk()->assertJsonPath('status', 'approved');
        $this->native($alice)->postJson("{$this->base}/files/{$result}/access", ['resource_type' => 'service_request', 'resource_id' => $created['request_id']])->assertOk();
        $this->native($bob)->postJson("{$this->base}/files/{$result}/access", ['resource_type' => 'service_request', 'resource_id' => $created['request_id']])->assertNotFound();
        $this->assertSame($agentAM->id, DB::table('service_requests')->where('id', $created['request_id'])->value('assigned_to'));
    }

    public function test_outbox_creates_deduplicated_notifications_and_preferences(): void
    {
        $user = $this->user();
        $this->member($user, $this->inst, 'student');
        DB::transaction(fn () => Outbox::emit('announcement.published', 'announcement.test.1', [$user->id, $user->id], 'announcement', 1, $this->inst->id));
        Artisan::call('campus:outbox');
        Artisan::call('campus:outbox'); // rejeu sans effet (T-NTF-01)
        $this->assertSame(1, UserNotification::query()->where('user_id', $user->id)->count());
        $this->assertSame('processed', OutboxEvent::query()->where('event_key', 'announcement.test.1')->value('status'));
        // Aucun fournisseur push : livraison consignée, notification interne conservée.
        $this->assertSame('skipped', NotificationDelivery::query()->where('channel', 'push')->value('status'));

        $token = $this->nativeLogin($user);
        $list = $this->native($token)->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('unread_count', 1)->json();
        $this->assertTrue($list['items'][0]['available']);
        $this->native($token)->postJson("/api/v1/me/notifications/{$list['items'][0]['id']}/read")->assertNoContent();
        $this->native($token)->getJson('/api/v1/me/notifications?unread=1')->assertJsonCount(0, 'items');
        $other = $this->user();
        $this->native($this->nativeLogin($other))->postJson("/api/v1/me/notifications/{$list['items'][0]['id']}/read")->assertNotFound();

        $this->native($token)->putJson('/api/v1/me/notification-preferences', ['preferences' => [['kind' => 'announcement.published', 'channel' => 'push', 'enabled' => false]]])
            ->assertOk()->assertJsonPath('preferences.0.enabled', false);
        $this->native($token)->putJson('/api/v1/me/notification-preferences', ['preferences' => [['kind' => 'x', 'channel' => 'in_app', 'enabled' => false]]])->assertStatus(422);
        DB::transaction(fn () => Outbox::emit('announcement.published', 'announcement.test.2', [$user->id], 'announcement', 2, $this->inst->id));
        Artisan::call('campus:outbox');
        $second = UserNotification::query()->where('event_key', 'announcement.test.2')->first();
        $this->assertNotNull($second);
        $this->assertSame(0, NotificationDelivery::query()->where('notification_id', $second->id)->count());

        // ACC-13 « Tout marquer comme lu » : limité au compte.
        DB::transaction(fn () => Outbox::emit('announcement.published', 'announcement.test.3', [$user->id, $other->id], 'announcement', 3, $this->inst->id));
        Artisan::call('campus:outbox');
        $this->native($token)->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
        $this->native($token)->getJson('/api/v1/me/notifications?unread=1')->assertJsonCount(0, 'items')->assertJsonPath('unread_count', 0);
        $this->assertSame(1, UserNotification::query()->where('user_id', $other->id)->whereNull('read_at')->count());
    }

    public function test_support_tickets_visible_to_requester_and_assigned_agent_only(): void
    {
        $agent = $this->user();
        $this->central($agent, 'support_agent');
        $requester = $this->user();
        $this->member($requester, $this->inst, 'student');
        $token = $this->nativeLogin($requester);
        $ticket = $this->native($token)->postJson('/api/v1/support/tickets', ['institution_id' => $this->inst->id, 'category' => 'security',
            'subject' => 'Connexion suspecte', 'body' => 'Alerte reçue'])->assertCreated()->json();
        $this->native($token)->postJson('/api/v1/support/tickets', ['institution_id' => $this->institution()->id, 'category' => 'other',
            'subject' => 'x', 'body' => 'y'])->assertStatus(422);
        $intruder = $this->user();
        $this->native($this->nativeLogin($intruder))->getJson("/api/v1/support/tickets/{$ticket['ticket_id']}")->assertNotFound();

        $this->webLogin($agent, 'central', 'support_agent');
        $this->web()->getJson('/api/v1/support/tickets')->assertOk()->assertJsonCount(1, 'tickets')->assertJsonPath('tickets.0.priority', 'high');
        $this->web()->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['body' => 'Diagnostic interne', 'status' => 'pending', 'visibility' => 'internal'])->assertOk();
        $this->web()->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['body' => 'Mot de passe réinitialisé par vos soins ?', 'status' => 'pending', 'visibility' => 'public'])->assertOk();
        $events = $this->native($token)->getJson("/api/v1/support/tickets/{$ticket['ticket_id']}")->assertOk()->json('events');
        $this->assertCount(2, $events);
        $this->native($token)->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['body' => 'x', 'status' => 'resolved', 'visibility' => 'public'])->assertStatus(403);
        // ACC-12 (KNOWN_ISSUES §L1) : auteur, contexte, filtre multi-statuts, clôture sans message.
        $this->assertTrue($events[0]['mine']);
        $this->assertFalse($events[1]['mine']);
        $this->native($token)->getJson("/api/v1/support/tickets/{$ticket['ticket_id']}")->assertJsonPath('institution_name', $this->inst->name);
        $this->native($token)->getJson('/api/v1/support/tickets?status=pending,escalated,resolved')->assertOk()->assertJsonCount(1, 'tickets');
        $this->native($token)->getJson('/api/v1/support/tickets?status=open,closed')->assertOk()->assertJsonCount(0, 'tickets');
        $this->native($token)->getJson('/api/v1/support/tickets?status=pending,bogus')->assertStatus(422);
        $this->native($token)->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['status' => 'pending', 'visibility' => 'public'])->assertStatus(422);
        $this->native($token)->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['status' => 'closed', 'visibility' => 'public'])->assertOk();
        $this->native($token)->getJson('/api/v1/support/tickets?status=closed')->assertOk()->assertJsonCount(1, 'tickets');
        $this->native($token)->postJson("/api/v1/support/tickets/{$ticket['ticket_id']}/events", ['body' => 'Merci, c\'est réglé', 'status' => 'closed', 'visibility' => 'public'])->assertStatus(403); // déjà clôturé
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.status_changed', 'object_id' => $ticket['ticket_id']]);
    }

    public function test_public_profiles_contact_requests_and_aggregated_reports(): void
    {
        $comms = $this->user();
        $this->central($comms, 'central_communication');
        $this->webLogin($comms, 'central', 'central_communication');
        $profile = ['description' => 'Université publique', 'slug' => 'univ-test', 'action' => 'save_draft', 'revision' => 0];
        $this->web()->putJson("/api/v1/central/public-institutions/{$this->inst->id}", $profile)->assertOk()->assertJsonPath('status', 'draft');
        $this->getJson('/api/v1/public/institutions/univ-test')->assertNotFound(); // T-PUB-03 : brouillon invisible
        $this->web()->putJson("/api/v1/central/public-institutions/{$this->inst->id}", ['action' => 'publish'] + $profile)->assertStatus(409);
        $this->web()->putJson("/api/v1/central/public-institutions/{$this->inst->id}", ['action' => 'publish', 'revision' => 1] + $profile)->assertOk();
        $public = $this->getJson('/api/v1/public/institutions/univ-test')->assertOk()->json('public_profile');
        $this->assertSame(['institution_id', 'slug', 'name', 'city', 'type', 'description', 'logo_asset_key', 'published_at'], array_keys($public));
        $this->getJson('/api/v1/public/institutions?q='.urlencode($this->inst->name))->assertJsonCount(1, 'public_items');
        $this->inst->update(['status' => 'suspended']);
        $this->getJson('/api/v1/public/institutions/univ-test')->assertNotFound(); // suspension → retrait immédiat

        // T-PUB-02 : même clé → une demande ; pas de lecture publique.
        $contact = ['name' => 'Visiteur', 'email' => 'visiteur@example.org', 'type' => 'demo', 'message' => 'Démonstration ?'];
        $this->resetAuth();
        $ref = $this->withHeaders(['Idempotency-Key' => 'contact-key-001'])->postJson('/api/v1/public/contact-requests', $contact)->assertCreated()->json('reference');
        $this->withHeaders(['Idempotency-Key' => 'contact-key-001'])->postJson('/api/v1/public/contact-requests', $contact)->assertOk()->assertJsonPath('reference', $ref);
        $this->withHeaders(['Idempotency-Key' => 'contact-key-001'])->postJson('/api/v1/public/contact-requests', ['message' => 'Autre'] + $contact)->assertStatus(409);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'public.contact_received', 'details' => json_encode(['email' => 'visiteur@example.org'])]);
        $this->webLogin($comms, 'central', 'central_communication');
        $item = $this->web()->getJson('/api/v1/central/contact-requests')->assertOk()->json('items.0');
        $this->web()->patchJson("/api/v1/central/contact-requests/{$item['id']}", ['status' => 'closed', 'revision' => 1])->assertOk()->assertJsonPath('revision', 2);

        // T-STA-01 / T-STA-02 : agrégats sans données de l'autre établissement ni nominatives.
        $this->inst->update(['status' => 'active']);
        $mine = $this->academic($this->inst);
        $this->enroll($this->studentRecord($this->inst), $mine);
        $other = $this->institution();
        $this->enroll($this->studentRecord($other), $this->academic($other));
        $admin = $this->user();
        $this->member($admin, $this->inst, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $job = $this->web()->postJson("{$this->base}/reports", ['kind' => 'enrollments', 'period' => '2026-09-01/2027-07-31', 'filters' => []])->assertStatus(202)->json('job_id');
        $report = $this->web()->getJson("{$this->base}/reports/{$job}")->assertOk()->json();
        $this->assertSame(1, $report['result']['total']);
        $this->assertStringNotContainsString('Nom', json_encode($report));
        $otherAdmin = $this->user();
        $this->member($otherAdmin, $other, 'institution_admin');
        $this->webLogin($otherAdmin, 'local', 'institution_admin');
        $this->web()->getJson("/api/v1/institutions/{$other->id}/reports/{$job}")->assertNotFound();

        $central = $this->user();
        $this->central($central, 'central_admin');
        $this->webLogin($central, 'central', 'central_admin');
        $metrics = $this->web()->getJson('/api/v1/central/metrics?period=2026-01-01/2027-12-31')->assertOk()->json('aggregated_metrics');
        $this->assertGreaterThanOrEqual(2, $metrics['active_enrollments']);
        $this->assertStringNotContainsString('MAT', json_encode($metrics));
    }
}
