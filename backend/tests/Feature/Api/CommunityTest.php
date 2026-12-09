<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\OutboxEvent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class CommunityTest extends TestCase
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

    private function student(?object $academic = null): array
    {
        $user = $this->user();
        $membership = $this->member($user, $this->inst, 'student');
        if ($academic !== null) {
            $this->enroll($this->studentRecord($this->inst, $membership), $academic);
        }

        return [$user, $membership, $this->nativeLogin($user)];
    }

    public function test_library_restricted_items_are_not_downloadable(): void
    {
        $librarian = $this->user();
        $this->member($librarian, $this->inst, 'librarian');
        $this->webLogin($librarian, 'local', 'librarian');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $file = $this->web()->post("{$this->base}/files", ['file' => UploadedFile::fake()->createWithContent('cours.pdf', $pdf)], ['Accept' => 'application/json'])->json('file_id');
        $base = ['author' => 'A. Auteur', 'domain' => 'Droit', 'license' => 'Tous droits réservés'];
        $open = $this->web()->postJson("{$this->base}/library-items", ['title' => 'Manuel libre', 'file_id' => $file,
            'access_rule' => ['audience' => 'institution', 'download' => true], 'license' => 'CC BY'] + $base)->assertCreated()->json('item_id');
        $noticeOnly = $this->web()->postJson("{$this->base}/library-items", ['title' => 'Ouvrage protégé', 'file_id' => $file,
            'access_rule' => ['audience' => 'institution', 'download' => false]] + $base)->assertCreated()->json('item_id');
        $teachersOnly = $this->web()->postJson("{$this->base}/library-items", ['title' => 'Guide enseignant', 'external_url' => 'https://editeur.example/guide',
            'access_rule' => ['audience' => 'roles', 'roles' => ['teacher'], 'download' => false]] + $base)->assertCreated()->json('item_id');
        $this->web()->postJson("{$this->base}/library-items", ['title' => 'X', 'access_rule' => ['audience' => 'institution', 'download' => true]] + $base)
            ->assertStatus(422)->assertJsonPath('error.code', 'LOCATION_REQUIRED');

        [, , $token] = $this->student();
        $items = $this->native($token)->getJson("{$this->base}/library-items")->assertOk()->json('items');
        $this->assertEqualsCanonicalizing([$open, $noticeOnly], array_column($items, 'id')); // T-BIB-02
        $this->assertTrue(collect($items)->firstWhere('id', $open)['can_download']);
        $this->native($token)->postJson("{$this->base}/files/{$file}/access", ['resource_type' => 'library_item', 'resource_id' => $open])->assertOk();
        // T-BIB-01 : accès limité → téléchargement rejeté côté serveur.
        $this->native($token)->postJson("{$this->base}/files/{$file}/access", ['resource_type' => 'library_item', 'resource_id' => $noticeOnly])->assertNotFound();
        $this->native($token)->getJson("{$this->base}/library-items?q=Manuel")->assertJsonCount(1, 'items');
        $this->assertNotContains($teachersOnly, array_column($items, 'id'));
    }

    public function test_groups_posts_and_moderation_scope(): void
    {
        $a = $this->academic($this->inst);
        $life = $this->user();
        $this->member($life, $this->inst, 'campus_life');
        $this->webLogin($life, 'local', 'campus_life');
        $private = $this->web()->postJson("{$this->base}/community-groups", ['name' => 'Club privé', 'kind' => 'official', 'visibility' => 'private'])->assertCreated()->json('group_id');
        $this->web()->postJson("{$this->base}/community-groups/{$private}/posts", ['kind' => 'discussion', 'body' => 'Réservé'])->assertCreated(); // créateur membre actif

        [, $aliceM, $alice] = $this->student($a);
        [, $bobM, $bob] = $this->student();
        $this->native($alice)->postJson("{$this->base}/community-groups", ['name' => 'Officiel', 'kind' => 'official', 'visibility' => 'public'])->assertStatus(403);
        $revision = $this->native($alice)->postJson("{$this->base}/community-groups", ['name' => 'Révisions G1', 'kind' => 'revision', 'visibility' => 'public',
            'class_id' => $a->class->id])->assertCreated()->json('group_id');
        $post = $this->native($alice)->postJson("{$this->base}/community-groups/{$revision}/posts", ['kind' => 'revision', 'body' => 'Qui révise le TD 3 ?'])->assertCreated()->json('post_id');
        $this->native($alice)->postJson("{$this->base}/community-groups/{$revision}/posts", ['kind' => 'discussion', 'body' => 'Bonjour'])->assertCreated();
        $this->native($alice)->getJson("{$this->base}/community-groups/{$revision}/posts?kind=revision")->assertOk()->assertJsonCount(1, 'items'); // T-COM-02
        // Bob n'est pas du groupe annuel : groupe hors audience, introuvable.
        $this->native($bob)->getJson("{$this->base}/community-groups/{$revision}/posts")->assertNotFound();
        $this->native($bob)->postJson("{$this->base}/community-groups/{$revision}/memberships", ['action' => 'join'])->assertNotFound();
        // T-COM-01 : groupe privé → demande en attente, aucune lecture.
        $this->native($bob)->postJson("{$this->base}/community-groups/{$private}/memberships", ['action' => 'join'])->assertOk()->assertJsonPath('status', 'pending');
        $this->native($bob)->getJson("{$this->base}/community-groups/{$private}/posts")->assertNotFound();
        $this->webLogin($life, 'local', 'campus_life');
        $this->web()->postJson("{$this->base}/community-groups/{$private}/memberships", ['action' => 'approve', 'membership_id' => $bobM->id])->assertOk()->assertJsonPath('status', 'active');
        $this->native($bob)->getJson("{$this->base}/community-groups/{$private}/posts")->assertOk();

        $this->native($alice)->postJson("{$this->base}/posts/{$post}/comments", ['body' => 'Moi !'])->assertCreated();
        $this->native($alice)->postJson("{$this->base}/posts/{$post}/reactions", ['kind' => 'like'])->assertOk()->assertJsonPath('counts.like', 1);
        $this->native($alice)->postJson("{$this->base}/posts/{$post}/reactions", ['kind' => 'like'])->assertJsonPath('counts.like', 1);

        // F-COM-03 : signalement attribué au modérateur ; un modérateur d'une autre institution n'y accède pas.
        $moderator = $this->user();
        $this->member($moderator, $this->inst, 'moderator');
        $this->native($bob)->postJson("{$this->base}/moderation-reports", ['target_type' => 'post', 'target_id' => $post, 'reason' => 'Hors sujet'])->assertNotFound();
        $report = $this->native($alice)->postJson("{$this->base}/moderation-reports", ['target_type' => 'post', 'target_id' => $post, 'reason' => 'Doublon'])
            ->assertCreated()->json('report_id');
        $other = $this->institution();
        $foreignModerator = $this->user();
        $this->member($foreignModerator, $other, 'moderator');
        $this->webLogin($foreignModerator, 'local', 'moderator');
        $this->web()->getJson("/api/v1/institutions/{$other->id}/moderation-reports/{$report}")->assertNotFound();
        $this->webLogin($moderator, 'local', 'moderator');
        $this->web()->getJson("{$this->base}/moderation-reports/{$report}")->assertOk()->assertJsonPath('content.body', 'Qui révise le TD 3 ?');
        $this->web()->postJson("{$this->base}/moderation-reports/{$report}/decision", ['decision' => 'hide', 'reason' => 'Doublon avéré'])->assertOk();
        $this->native($alice)->getJson("{$this->base}/community-groups/{$revision}/posts")->assertJsonCount(1, 'items');
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.hide', 'object_id' => $report, 'reason' => 'Doublon avéré']);
    }

    public function test_messaging_privacy_idempotence_and_blocks(): void
    {
        [, $aM, $a] = $this->student();
        [, $bM, $b] = $this->student();
        [, $cM, $c] = $this->student();
        $conv = $this->native($a)->postJson("{$this->base}/conversations", ['kind' => 'private', 'member_ids' => [$bM->id]])->assertCreated()->json('conversation_id');
        $this->native($b)->postJson("{$this->base}/conversations", ['kind' => 'private', 'member_ids' => [$aM->id]])->assertOk()->assertJsonPath('conversation_id', $conv);

        $msg = ['body' => 'Salut', 'client_key' => 'client-key-0001'];
        $first = $this->native($a)->postJson("{$this->base}/conversations/{$conv}/messages", $msg)->assertCreated()->json('message_id');
        $this->native($a)->postJson("{$this->base}/conversations/{$conv}/messages", $msg)->assertOk()->assertJsonPath('message_id', $first); // T-MSG-02
        $this->assertSame(1, OutboxEvent::query()->where('event_key', "message.{$first}")->count());
        $this->native($a)->postJson("{$this->base}/conversations/{$conv}/messages", ['client_key' => 'client-key-0002'])->assertStatus(422);
        $this->native($b)->getJson("{$this->base}/conversations/{$conv}/messages")->assertOk()->assertJsonCount(1, 'messages');
        // T-MSG-01 : un tiers ne lit pas la conversation en changeant l'identifiant.
        $this->native($c)->getJson("{$this->base}/conversations/{$conv}/messages")->assertNotFound();

        // Groupe : un membre parti ne lit plus et ne reçoit plus.
        $group = $this->native($a)->postJson("{$this->base}/conversations", ['kind' => 'group', 'member_ids' => [$bM->id, $cM->id]])->assertCreated()->json('conversation_id');
        $this->native($c)->deleteJson("{$this->base}/conversations/{$group}/membership")->assertNoContent();
        $this->native($c)->getJson("{$this->base}/conversations/{$group}/messages")->assertNotFound();
        $after = $this->native($a)->postJson("{$this->base}/conversations/{$group}/messages", ['body' => 'Réunion', 'client_key' => 'client-key-0003'])->json('message_id');
        $recipients = OutboxEvent::query()->where('event_key', "message.{$after}")->first()->payload['recipients'];
        $this->assertNotContains($cM->user_id, $recipients);

        // T-MSG-03 : bloqué → ni nouvelle conversation privée ni message.
        $this->native($b)->postJson("{$this->base}/contact-blocks", ['blocked_id' => $aM->id])->assertCreated();
        $this->native($a)->postJson("{$this->base}/conversations/{$conv}/messages", ['body' => 'Encore', 'client_key' => 'client-key-0004'])
            ->assertStatus(403)->assertJsonPath('error.code', 'CONTACT_BLOCKED');
        $this->native($c)->postJson("{$this->base}/contact-blocks", ['blocked_id' => $aM->id])->assertCreated();
        $this->native($a)->postJson("{$this->base}/conversations", ['kind' => 'private', 'member_ids' => [$cM->id]])->assertStatus(403);
    }

    public function test_announcement_audience_and_event_capacity(): void
    {
        $g1 = $this->academic($this->inst);
        $g2 = $this->academic($this->inst);
        $teacherUser = $this->user();
        $this->assignment($g1, $this->teacherProfile($this->member($teacherUser, $this->inst, 'teacher')));
        [, , $inG1] = $this->student($g1);
        [, , $inG2] = $this->student($g2);

        $teacher = $this->nativeLogin($teacherUser);
        $this->native($teacher)->postJson("{$this->base}/announcements", ['title' => 'Tous', 'body' => 'x', 'audience' => 'institution'])
            ->assertStatus(403)->assertJsonPath('error.code', 'AUDIENCE_FORBIDDEN');
        $this->native($teacher)->postJson("{$this->base}/announcements", ['title' => 'G2', 'body' => 'x', 'audience' => 'class', 'class_id' => $g2->class->id])->assertStatus(403);
        $this->native($teacher)->postJson("{$this->base}/announcements", ['title' => 'TD reporté', 'body' => 'Le TD de lundi est reporté.', 'audience' => 'class',
            'class_id' => $g1->class->id, 'expires_at' => now()->addWeek()->toIso8601String()])->assertCreated();
        // T-ANN-01 : l'annonce de G1 n'apparaît ni à G2 ni à une autre institution.
        $this->native($inG1)->getJson("{$this->base}/me/announcements")->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'TD reporté');
        $this->native($inG2)->getJson("{$this->base}/me/announcements")->assertJsonCount(0, 'items');

        $organizer = $this->user();
        $this->member($organizer, $this->inst, 'campus_life');
        $this->webLogin($organizer, 'local', 'campus_life');
        $event = $this->web()->postJson("{$this->base}/events", ['title' => 'Conférence', 'description' => 'Carrières', 'venue' => 'Amphi A',
            'starts_at' => now()->addDays(10)->toIso8601String(), 'ends_at' => now()->addDays(10)->addHours(2)->toIso8601String(), 'capacity' => 1])
            ->assertCreated()->json('event_id');
        // T-ANN-02 : dernière place → une seule inscription réussit ; rejouer est sans effet.
        $this->native($inG1)->postJson("{$this->base}/events/{$event}/registrations", ['client_key' => 'reg-key-0001'])->assertCreated();
        $this->native($inG1)->postJson("{$this->base}/events/{$event}/registrations", ['client_key' => 'reg-key-0001'])->assertOk();
        $this->native($inG2)->postJson("{$this->base}/events/{$event}/registrations", ['client_key' => 'reg-key-0002'])->assertStatus(409)->assertJsonPath('error.code', 'EVENT_FULL');
        $this->native($inG1)->deleteJson("{$this->base}/events/{$event}/registrations")->assertNoContent();
        $this->native($inG2)->postJson("{$this->base}/events/{$event}/registrations", ['client_key' => 'reg-key-0002'])->assertCreated();
        $this->native($inG2)->getJson("{$this->base}/events")->assertJsonPath('items.0.remaining', 0)->assertJsonPath('items.0.registered', true);
    }
}
