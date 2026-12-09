<?php

namespace Tests\Feature\Api;

use App\Domain\Status;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Models\Membership;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Notifications\PasswordResetLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
    }

    public function test_invalid_credentials_return_a_generic_error(): void
    {
        $user = $this->user();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mauvais'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonStructure(['error' => ['code', 'message', 'fields', 'request_id']]);
        $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@test.invalid', 'password' => 'password'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_suspended_account_is_refused(): void
    {
        $user = $this->user(['status' => 'suspended']);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');
    }

    public function test_native_login_returns_a_token_and_opens_the_single_context(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $this->member($user, $institution, 'student');

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('channel', 'native')
            ->assertJsonPath('active_context.scope', 'local')
            ->assertJsonPath('active_context.role.code', 'student')
            ->assertJsonPath('active_context.institution_id', $institution->id);
        $this->assertNotEmpty($response->json('token'));

        $this->resetAuth();
        $this->native($response->json('token'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('context.role.code', 'student')
            ->assertJsonPath('account.email', $user->email);
    }

    public function test_web_login_uses_a_session_and_never_returns_a_token(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $this->member($user, $institution, 'institution_admin');

        $this->web()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('channel', 'web')->assertJsonMissingPath('token');
        $this->web()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('channel', 'web')
            ->assertJsonPath('context.role.code', 'institution_admin');
    }

    public function test_web_only_roles_are_hidden_from_the_native_channel(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $this->member($user, $institution, 'librarian');
        $this->central($user, 'central_admin');

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonCount(0, 'contexts')->assertJsonPath('web_only_count', 2)
            ->assertJsonPath('active_context', null);
    }

    public function test_a_user_cannot_select_a_context_he_does_not_hold(): void
    {
        $a = $this->institution();
        $b = $this->institution();
        $user = $this->user();
        $this->member($user, $a, 'student');
        $this->member($user, $a, 'teacher');
        $other = $this->user();
        $this->member($other, $b, 'institution_admin');

        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonCount(2, 'contexts')->assertJsonPath('active_context', null)->json('token');

        $this->resetAuth();
        $this->native($token)->postJson('/api/v1/auth/context', ['context_id' => 'ctx_'.str_repeat('0', 40)])
            ->assertForbidden()->assertJsonPath('error.code', 'CONTEXT_FORBIDDEN');

        $this->selectContext($token, 'local', 'teacher')->assertJsonPath('active_context.role.code', 'teacher');
        $this->resetAuth();
        $this->selectContext($token, 'local', 'student')
            ->assertJsonPath('active_context.role.code', 'student')
            ->assertJsonPath('context_revision', 2);
    }

    public function test_local_routes_require_a_matching_institution_context(): void
    {
        $a = $this->institution();
        $b = $this->institution();
        $user = $this->user();
        $this->member($user, $a, 'institution_admin');

        $this->webLogin($user, 'local', 'institution_admin');
        $this->web()->getJson("/api/v1/institutions/{$a->id}/role-assignments")->assertOk();
        $this->web()->getJson("/api/v1/institutions/{$b->id}/role-assignments")
            ->assertForbidden()->assertJsonPath('error.code', 'CONTEXT_MISMATCH');
    }

    public function test_revoked_role_is_refused_without_a_new_login(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');

        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->getJson("/api/v1/institutions/{$institution->id}/role-assignments")->assertOk();

        RoleAssignment::query()->update(['expires_at' => now()->subSecond()]);
        $this->web()->getJson("/api/v1/institutions/{$institution->id}/role-assignments")
            ->assertForbidden()->assertJsonPath('error.code', 'CONTEXT_REVOKED');
    }

    public function test_suspended_space_is_reported_as_suspended(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $this->webLogin($admin, 'local', 'institution_admin');
        $this->web()->getJson("/api/v1/institutions/{$institution->id}/role-assignments")->assertOk();

        // ACC-14 « Espace indisponible » : motif communiqué, sans autre information sur l'espace.
        $institution->update(['status' => Status::INSTITUTION_SUSPENDED]);
        $this->web()->getJson("/api/v1/institutions/{$institution->id}/role-assignments")
            ->assertForbidden()->assertJsonPath('error.code', 'CONTEXT_SUSPENDED');
        // Le contexte est retiré : la requête suivante demande un nouveau choix.
        $this->web()->getJson("/api/v1/institutions/{$institution->id}/role-assignments")
            ->assertForbidden()->assertJsonPath('error.code', 'CONTEXT_REQUIRED');
    }

    public function test_suspended_institution_closes_local_contexts(): void
    {
        $institution = $this->institution();
        $user = $this->user();
        $this->member($user, $institution, 'student');
        $token = $this->nativeLogin($user);

        $institution->update(['status' => Status::INSTITUTION_SUSPENDED]);
        $this->native($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('context', null);
    }

    public function test_logout_revokes_the_native_token(): void
    {
        $user = $this->user();
        $token = $this->nativeLogin($user);
        $this->native($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->resetAuth();
        $this->native($token)->getJson('/api/v1/auth/me')->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_sessions_can_be_listed_and_revoked(): void
    {
        $user = $this->user();
        $first = $this->nativeLogin($user);
        $second = $this->nativeLogin($user);

        $sessions = $this->native($first)->getJson('/api/v1/auth/sessions')->assertOk()->json('sessions');
        $this->assertCount(2, $sessions);
        $other = collect($sessions)->firstWhere('current', false);

        $this->resetAuth();
        $this->native($first)->deleteJson('/api/v1/auth/sessions/'.$other['id'])->assertNoContent();
        $this->resetAuth();
        $this->native($second)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->resetAuth();
        $this->native($first)->deleteJson('/api/v1/auth/sessions/tok_999999')->assertNotFound();
    }

    public function test_password_reset_is_neutral_single_use_and_revokes_sessions(): void
    {
        Notification::fake();
        $user = $this->user();
        $old = $this->nativeLogin($user);

        $this->postJson('/api/v1/auth/password/reset-requests', ['email' => 'inconnu@test.invalid'])->assertStatus(202);
        $this->postJson('/api/v1/auth/password/reset-requests', ['email' => $user->email])->assertStatus(202);

        $token = null;
        Notification::assertSentTo($user, PasswordResetLink::class, function ($n) use (&$token) {
            $token = (fn () => $this->token)->call($n);

            return true;
        });

        $payload = ['token' => $token, 'password' => 'NouveauSecret2026', 'password_confirmation' => 'NouveauSecret2026'];
        $this->postJson('/api/v1/auth/password/reset', $payload)->assertNoContent();
        $this->postJson('/api/v1/auth/password/reset', $payload)->assertStatus(422)->assertJsonPath('error.code', 'RESET_TOKEN_INVALID');

        $this->resetAuth();
        $this->native($old)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'NouveauSecret2026'])->assertOk();
    }

    public function test_membership_request_and_registrar_decision(): void
    {
        $institution = $this->institution();
        $student = $this->studentRecord($institution, matricule: 'CI-2026-001');
        $applicant = $this->user();
        $registrar = $this->user();
        $this->member($registrar, $institution, 'registrar');

        $token = $this->nativeLogin($applicant);
        $this->native($token)->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $applicant->email, 'matricule' => 'CI-2026-001',
        ])->assertCreated()->assertJsonPath('status', 'pending');

        // Un second compte ne peut rattacher le même matricule (T-AUTH-01).
        $intruder = $this->user();
        $this->resetAuth();
        $this->native($this->nativeLogin($intruder))->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $intruder->email, 'matricule' => 'CI-2026-001',
        ])->assertStatus(409)->assertJsonPath('error.code', 'MATRICULE_ALREADY_LINKED');

        // Pendant l'examen, aucun contexte local n'est ouvert.
        $this->resetAuth();
        $this->native($token)->getJson('/api/v1/auth/contexts')->assertJsonCount(0, 'contexts');

        $this->resetAuth();
        $this->webLogin($registrar, 'local', 'registrar');
        $item = $this->web()->getJson("/api/v1/institutions/{$institution->id}/membership-requests")
            ->assertOk()->assertJsonPath('items.0.student.matricule', 'CI-2026-001')->json('items.0');

        $this->web()->postJson("/api/v1/institutions/{$institution->id}/membership-requests/{$item['id']}/decisions", [
            'decision' => 'approve', 'revision' => $item['revision'] + 1,
        ])->assertStatus(409)->assertJsonPath('error.code', 'REVISION_CONFLICT');
        $this->web()->postJson("/api/v1/institutions/{$institution->id}/membership-requests/{$item['id']}/decisions", [
            'decision' => 'approve', 'revision' => $item['revision'],
        ])->assertOk()->assertJsonPath('status', 'active');

        $this->assertSame($item['id'], $student->fresh()->membership_id);
        $this->assertDatabaseHas('outbox_events', ['kind' => 'membership.decided']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.approved']);

        $this->resetAuth();
        $this->native($token)->getJson('/api/v1/auth/contexts')
            ->assertJsonCount(1, 'contexts')->assertJsonPath('contexts.0.role.code', 'student');
    }

    public function test_applicant_can_follow_his_own_requests(): void
    {
        $institution = $this->institution();
        $this->studentRecord($institution, matricule: 'CI-2026-002');
        $applicant = $this->user();
        $registrar = $this->user();
        $this->member($registrar, $institution, 'registrar');

        $token = $this->nativeLogin($applicant);
        $this->native($token)->getJson('/api/v1/auth/membership-requests')->assertOk()->assertJsonCount(0, 'items');
        $id = $this->native($token)->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $applicant->email, 'matricule' => 'CI-2026-002',
        ])->assertCreated()->json('request_id');

        $this->resetAuth();
        $this->native($token)->getJson('/api/v1/auth/membership-requests')->assertOk()
            ->assertJsonPath('items.0.request_id', $id)->assertJsonPath('items.0.status', 'pending')
            ->assertJsonPath('items.0.institution.name', $institution->name)
            ->assertJsonPath('items.0.decided_at', null)->assertJsonPath('items.0.reason', null)
            ->assertJsonMissingPath('items.0.student');

        $this->resetAuth();
        $this->webLogin($registrar, 'local', 'registrar');
        $revision = $this->web()->getJson("/api/v1/institutions/{$institution->id}/membership-requests")->json('items.0.revision');
        $this->web()->postJson("/api/v1/institutions/{$institution->id}/membership-requests/{$id}/decisions", [
            'decision' => 'refuse', 'reason' => 'Pièces insuffisantes.', 'revision' => $revision,
        ])->assertOk();

        $this->resetAuth();
        $item = $this->native($token)->getJson('/api/v1/auth/membership-requests')->assertOk()
            ->assertJsonPath('items.0.status', 'refused')->assertJsonPath('items.0.reason', 'Pièces insuffisantes.')
            ->json('items.0');
        $this->assertNotNull($item['decided_at']);
        $this->assertMatchesRegularExpression('/^RAT-\d{4}-\d{4,}$/', $item['reference']);

        // Les demandes d'un autre compte ne sont jamais listées.
        $this->resetAuth();
        $this->native($this->nativeLogin($this->user()))->getJson('/api/v1/auth/membership-requests')->assertJsonCount(0, 'items');
    }

    public function test_membership_request_requires_a_verified_email(): void
    {
        $institution = $this->institution();
        $this->studentRecord($institution, matricule: 'X1');
        $user = $this->user(['email_verified_at' => null]);
        $token = $this->nativeLogin($user);

        $this->native($token)->postJson('/api/v1/auth/membership-requests', [
            'institution_id' => $institution->id, 'email' => $user->email, 'matricule' => 'X1',
        ])->assertStatus(422)->assertJsonPath('error.code', 'EMAIL_NOT_VERIFIED');

        $verify = EmailVerificationController::tokenFor($user, time() + 60);
        $this->postJson('/api/v1/auth/email/verify', ['token' => $verify])->assertNoContent();
        $this->postJson('/api/v1/auth/email/verify', ['token' => $verify.'x'])->assertStatus(422);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_role_assignment_rules(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $adminMembership = $this->member($admin, $institution, 'institution_admin');
        $colleague = $this->user();
        $colleagueMembership = Membership::query()->create(['institution_id' => $institution->id, 'user_id' => $colleague->id, 'status' => 'active']);
        $roles = Role::query()->pluck('id', 'code');

        $this->webLogin($admin, 'local', 'institution_admin');
        $base = "/api/v1/institutions/{$institution->id}/role-assignments";

        // Auto-élévation, rôle central et rôle d'administration locale refusés.
        $this->web()->postJson($base, ['membership_id' => $adminMembership->id, 'role_id' => $roles['teacher'], 'reason' => 'test'])
            ->assertForbidden()->assertJsonPath('error.code', 'SELF_ELEVATION');
        $this->web()->postJson($base, ['membership_id' => $colleagueMembership->id, 'role_id' => $roles['central_admin'], 'reason' => 'test'])
            ->assertForbidden()->assertJsonPath('error.code', 'ROLE_NOT_DELEGABLE');
        $this->web()->postJson($base, ['membership_id' => $colleagueMembership->id, 'role_id' => $roles['institution_admin'], 'reason' => 'test'])
            ->assertForbidden()->assertJsonPath('error.code', 'ROLE_NOT_DELEGABLE');

        $id = $this->web()->postJson($base, ['membership_id' => $colleagueMembership->id, 'role_id' => $roles['teacher'], 'reason' => 'Recrutement'])
            ->assertCreated()->json('assignment_id');
        $this->web()->postJson($base, ['membership_id' => $colleagueMembership->id, 'role_id' => $roles['teacher'], 'reason' => 'doublon'])
            ->assertStatus(409);

        $this->web()->deleteJson("{$base}/{$id}", ['reason' => 'Fin de contrat'])->assertNoContent();
        $this->assertNotNull(RoleAssignment::query()->find($id)->expires_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.revoked', 'reason' => 'Fin de contrat']);
    }

    public function test_native_token_cannot_use_web_only_permission(): void
    {
        $institution = $this->institution();
        $admin = $this->user();
        $this->member($admin, $institution, 'institution_admin');
        $token = $this->nativeLogin($admin);

        $this->native($token)->getJson("/api/v1/institutions/{$institution->id}/role-assignments")
            ->assertForbidden()->assertJsonPath('error.code', 'WEB_ONLY');
    }
}
