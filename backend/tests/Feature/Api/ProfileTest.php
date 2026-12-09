<?php

namespace Tests\Feature\Api;

use App\Notifications\VerifyEmailLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

/** ACC-09 Profil et sécurité : coordonnées, photo, rattachements en lecture seule (KNOWN_ISSUES §H). */
class ProfileTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
    }

    public function test_holder_updates_phone_and_must_confirm_a_new_email(): void
    {
        Notification::fake();
        $user = $this->user(['email_verified_at' => now()]);
        $other = $this->user();
        $token = $this->nativeLogin($user);

        $this->native($token)->getJson('/api/v1/me/profile')->assertOk()
            ->assertJsonPath('profile.email', $user->email)->assertJsonPath('profile.avatar', null);

        // Le nom n'est pas modifiable par le titulaire : il est ignoré.
        $this->native($token)->patchJson('/api/v1/me/profile', ['phone' => '+225 07 00 00 00 01', 'first_name' => 'Autre'])
            ->assertOk()->assertJsonPath('profile.phone', '+225 07 00 00 00 01')
            ->assertJsonPath('profile.first_name', $user->first_name)->assertJsonPath('email_verification_sent', false);

        $this->native($token)->patchJson('/api/v1/me/profile', ['email' => $other->email])
            ->assertUnprocessable()->assertJsonPath('error.fields.email.0', 'Cette adresse est déjà utilisée.');
        $this->native($token)->patchJson('/api/v1/me/profile', ['phone' => 'abc'])->assertUnprocessable();

        $this->native($token)->patchJson('/api/v1/me/profile', ['email' => 'nouvelle@exemple.test'])
            ->assertOk()->assertJsonPath('profile.email', 'nouvelle@exemple.test')
            ->assertJsonPath('profile.email_verified', false)->assertJsonPath('email_verification_sent', true);
        Notification::assertSentTo($user->refresh(), VerifyEmailLink::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.profile_updated', 'object_id' => $user->id]);
    }

    public function test_avatar_accepts_only_own_clean_images(): void
    {
        $user = $this->user();
        $intruder = $this->user();
        $token = $this->nativeLogin($user);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

        $image = $this->native($token)->post('/api/v1/me/files', ['file' => UploadedFile::fake()->createWithContent('photo.png', $png)], ['Accept' => 'application/json'])
            ->assertCreated()->json('file_id');
        $document = $this->native($token)->post('/api/v1/me/files', ['file' => UploadedFile::fake()->createWithContent('cv.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertCreated()->json('file_id');

        $this->native($token)->putJson('/api/v1/me/avatar', ['file_id' => $document])
            ->assertUnprocessable()->assertJsonPath('error.code', 'AVATAR_TYPE');
        $this->native($token)->putJson('/api/v1/me/avatar', ['file_id' => $image])
            ->assertOk()->assertJsonStructure(['profile' => ['avatar' => ['url', 'expires_at']]]);

        $intruderToken = $this->nativeLogin($intruder);
        $this->native($intruderToken)->putJson('/api/v1/me/avatar', ['file_id' => $image])
            ->assertUnprocessable()->assertJsonPath('error.code', 'FILE_NOT_FOUND');

        $this->native($token)->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('profile.avatar', null);
    }

    public function test_memberships_are_read_only_and_masked(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $membership = $this->member($user, $institution, 'student');
        $student = $this->studentRecord($institution, $membership, 'ETU-2026');
        $academic = $this->academic($institution);
        $this->enroll($student, $academic);
        $token = $this->nativeLogin($user);

        $item = $this->native($token)->getJson('/api/v1/me/memberships')->assertOk()->json('items.0');
        $this->assertSame($institution->id, $item['institution']['id']);
        $this->assertSame('student', $item['kind']);
        $this->assertSame('•••• 2026', $item['reference']);
        $this->assertStringNotContainsString('ETU', json_encode($item, JSON_UNESCAPED_UNICODE));
        $this->assertSame($academic->level->name.' · '.$academic->program->name, $item['program']);
        $this->assertNotEmpty($item['roles']);

        // Un rattachement non actif n'apparaît pas.
        DB::table('institution_users')->where('id', $membership->id)->update(['status' => 'suspended']);
        $this->native($token)->getJson('/api/v1/me/memberships')->assertOk()->assertJsonCount(0, 'items');
    }
}
