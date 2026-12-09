<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Models\Membership;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AccountActivationLink;
use App\Notifications\AccountAlreadyExists;
use App\Notifications\InvitationLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

/** Option C (KNOWN_ISSUES §G1) : création de compte par l'étudiant et activation depuis le lien reçu. */
class RegistrationTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    private const PASSWORD = 'Nouveau-secret-2027';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Notification::fake();
    }

    private function activationToken(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, AccountActivationLink::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });

        return $token;
    }

    public function test_registration_creates_an_inactive_identity_and_activation_opens_a_native_session(): void
    {
        $this->postJson('/api/v1/auth/register', ['first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'Awa.Kone@test.invalid'])
            ->assertStatus(202)->assertJsonPath('status', 'accepted');
        $user = User::query()->where('email', 'awa.kone@test.invalid')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, Membership::query()->where('user_id', $user->id)->count());

        // Aucune connexion possible avant l'activation (aucun mot de passe connu).
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        $token = $this->activationToken($user);
        $this->postJson('/api/v1/auth/activate', ['token' => $token, 'password' => 'court', 'password_confirmation' => 'court'])
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $response = $this->postJson('/api/v1/auth/activate', [
            'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'device_name' => 'Téléphone test',
        ])->assertOk()->assertJsonPath('channel', 'native')->assertJsonPath('account.email_verified', true)
            ->assertJsonPath('account.first_name', 'Awa')->assertJsonCount(0, 'contexts');
        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Lien à usage unique.
        $this->postJson('/api/v1/auth/activate', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertStatus(422)->assertJsonPath('error.code', 'ACTIVATION_TOKEN_INVALID');

        $this->resetAuth();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
    }

    public function test_activation_opens_a_web_session(): void
    {
        $this->postJson('/api/v1/auth/register', ['first_name' => 'Yao', 'last_name' => 'Kouassi', 'email' => 'yao@test.invalid'])->assertStatus(202);
        $user = User::query()->where('email', 'yao@test.invalid')->firstOrFail();

        $this->web()->postJson('/api/v1/auth/activate', [
            'token' => $this->activationToken($user), 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('channel', 'web')->assertJsonMissingPath('token');
        $this->web()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('account.email_verified', true);
    }

    public function test_registration_never_reveals_an_existing_account(): void
    {
        $existing = $this->user(['email' => 'deja@test.invalid', 'email_verified_at' => now()]);
        $this->postJson('/api/v1/auth/register', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'DEJA@test.invalid'])
            ->assertStatus(202)->assertJsonPath('status', 'accepted');
        Notification::assertSentTo($existing, AccountAlreadyExists::class);
        Notification::assertNotSentTo($existing, AccountActivationLink::class);
        $this->assertSame($existing->first_name, $existing->fresh()->first_name);
        $this->assertSame(1, User::query()->where('email', 'deja@test.invalid')->count());

        // Compte suspendu : aucun message, réponse identique.
        $suspended = $this->user(['status' => 'suspended', 'email_verified_at' => null]);
        $this->postJson('/api/v1/auth/register', ['first_name' => 'X', 'last_name' => 'Y', 'email' => $suspended->email])->assertStatus(202);
        Notification::assertNothingSentTo($suspended);
    }

    public function test_registering_again_before_activation_resends_a_link_and_corrects_the_name(): void
    {
        $this->postJson('/api/v1/auth/register', ['first_name' => 'Amnai', 'last_name' => 'Diallo', 'email' => 'amani@test.invalid'])->assertStatus(202);
        $this->postJson('/api/v1/auth/register', ['first_name' => 'Amani', 'last_name' => 'Diallo', 'email' => 'amani@test.invalid'])->assertStatus(202);
        $user = User::query()->where('email', 'amani@test.invalid')->sole();
        $this->assertSame('Amani', $user->first_name);
        Notification::assertSentToTimes($user, AccountActivationLink::class, 2);
    }

    public function test_forged_or_expired_activation_tokens_are_refused(): void
    {
        $user = $this->user(['email_verified_at' => null]);
        $body = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $expired = RegistrationController::tokenFor($user, time() - 1);
        foreach (['abc', "{$user->id}.9999999999.forge", $expired] as $token) {
            $this->postJson('/api/v1/auth/activate', $body + ['token' => $token])
                ->assertStatus(422)->assertJsonPath('error.code', 'ACTIVATION_TOKEN_INVALID');
        }
        // Une confirmation d'adresse (autre usage) ne vaut pas activation.
        $verify = EmailVerificationController::tokenFor($user, time() + 60);
        $this->postJson('/api/v1/auth/activate', $body + ['token' => $verify])->assertStatus(422);
    }

    public function test_invited_teacher_without_account_activates_from_the_link(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->postJson("/api/v1/institutions/{$institution->id}/teacher-invitations", [
            'email' => 'nouvelle.enseignante@test.invalid', 'professional_code' => 'ENS-77', 'speciality' => 'Chimie',
        ])->assertCreated();
        $token = null;
        Notification::assertSentOnDemand(InvitationLink::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });
        $this->web()->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->resetAuth();
        $this->flushSession();
        $this->flushHeaders();

        $link = ['institution_id' => $institution->id, 'token' => $token];
        $this->postJson('/api/v1/auth/invitations/preview', ['institution_id' => $institution->id, 'token' => str_repeat('x', 64)])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
        $this->postJson('/api/v1/auth/invitations/preview', $link)->assertOk()
            ->assertJsonPath('institution.name', $institution->name)->assertJsonPath('email', 'nouvelle.enseignante@test.invalid')
            ->assertJsonPath('role', 'teacher')->assertJsonPath('account_exists', false);

        $response = $this->postJson('/api/v1/auth/invitations/activate', $link + [
            'first_name' => 'Fatou', 'last_name' => 'Traoré', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('account.email_verified', true)->assertJsonPath('active_context.role.code', 'teacher');
        $this->assertNotEmpty($response->json('token'));

        $teacher = Teacher::query()->where('institution_id', $institution->id)->sole();
        $this->assertSame('active', $teacher->status);
        $this->assertSame('ENS-77', $teacher->professional_code);
        $this->assertSame('Chimie', $teacher->speciality);

        // Invitation consommée.
        $this->postJson('/api/v1/auth/invitations/preview', $link)->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
    }

    public function test_invitation_activation_refuses_an_existing_account(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $known = $this->user();
        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->postJson("/api/v1/institutions/{$institution->id}/teacher-invitations", ['email' => $known->email])->assertCreated();
        $token = null;
        Notification::assertSentOnDemand(InvitationLink::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });
        $this->resetAuth();
        $this->flushSession();
        $this->flushHeaders();

        $link = ['institution_id' => $institution->id, 'token' => $token];
        $this->postJson('/api/v1/auth/invitations/preview', $link)->assertOk()->assertJsonPath('account_exists', true);
        $this->postJson('/api/v1/auth/invitations/activate', $link + [
            'first_name' => 'A', 'last_name' => 'B', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_EXISTS');
        $this->assertNotSame(self::PASSWORD, $known->fresh()->password_hash);
        $this->assertTrue(Hash::check('password', $known->fresh()->password_hash));
    }
}
