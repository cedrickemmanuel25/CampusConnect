<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class CareerTest extends TestCase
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

    public function test_company_offer_application_lifecycle(): void
    {
        $officer = $this->user();
        $this->central($officer, 'career_officer');
        $recruiterA = $this->user();
        $recruiterB = $this->user();
        $studentUser = $this->user(['first_name' => 'Awa']);
        $this->member($studentUser, $this->inst, 'student');

        // F-PRO-01 : soumission, l'entreprise non vérifiée ne publie pas (T-PRO-01).
        $this->webLogin($recruiterA);
        $companyA = $this->web()->postJson('/api/v1/companies', ['name' => 'Entreprise A', 'contact_email' => 'rh@a.test'])
            ->assertCreated()->assertJsonPath('status', 'pending')->json('company_id');
        $this->web()->postJson('/api/v1/offers', ['company_id' => $companyA, 'title' => 'Stage', 'kind' => 'internship', 'location' => 'Abidjan',
            'description' => 'Mission', 'expires_at' => now()->addMonth()->toIso8601String()])->assertForbidden();
        $this->web()->getJson('/api/v1/offers')->assertForbidden(); // compte non étudiant
        $this->webLogin($recruiterB);
        $companyB = $this->web()->postJson('/api/v1/companies', ['name' => 'Entreprise B', 'contact_email' => 'rh@b.test'])->json('company_id');

        $this->webLogin($officer, 'central', 'career_officer');
        $offer = ['company_id' => $companyA, 'title' => 'Stage data', 'kind' => 'internship', 'location' => 'Abidjan',
            'description' => 'Analyse de données', 'expires_at' => now()->addMonth()->toIso8601String(), 'publish' => true];
        $this->web()->postJson('/api/v1/offers', $offer)->assertUnprocessable()->assertJsonPath('error.code', 'COMPANY_NOT_VERIFIED');
        $this->web()->getJson('/api/v1/companies?status=pending')->assertOk()->assertJsonCount(2, 'items');
        $this->web()->postJson("/api/v1/companies/{$companyA}/verification", ['decision' => 'reject'])->assertUnprocessable();
        $this->web()->postJson("/api/v1/companies/{$companyA}/verification", ['decision' => 'verify'])->assertOk()->assertJsonPath('status', 'verified');
        $this->web()->postJson("/api/v1/companies/{$companyB}/verification", ['decision' => 'verify'])->assertOk();

        $this->webLogin($recruiterA, 'company', 'recruiter');
        $offerId = $this->web()->postJson('/api/v1/offers', $offer)->assertCreated()->assertJsonPath('status', 'published')->json('offer_id');
        $this->web()->postJson('/api/v1/offers', ['company_id' => $companyB] + $offer)->assertForbidden();
        $draftId = $this->web()->postJson('/api/v1/offers', ['publish' => false, 'title' => 'Brouillon'] + $offer)->assertCreated()
            ->assertJsonPath('status', 'draft')->json('offer_id');

        // F-PRO-02 : profil, CV privé, candidature explicite.
        $token = $this->nativeLogin($studentUser);
        $this->native($token)->getJson('/api/v1/offers')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $offerId)
            ->assertJsonPath('items.0.company.verified', true);
        $this->native($token)->getJson("/api/v1/offers/{$draftId}")->assertNotFound();
        $this->native($token)->putJson('/api/v1/me/professional-profile', ['headline' => 'Étudiante en data', 'skills' => ['SQL', 'Python'], 'summary' => 'Résumé'])
            ->assertOk()->assertJsonPath('profile.skills.1', 'Python');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $cv = $this->native($token)->post('/api/v1/me/files', ['file' => UploadedFile::fake()->createWithContent('cv.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertCreated()->json('file_id');
        $apply = ['cv_file_id' => $cv, 'profile_snapshot' => ['headline' => 'Étudiante en data', 'skills' => ['SQL']], 'message' => 'Motivée', 'consent' => true];
        $this->native($token)->postJson("/api/v1/offers/{$offerId}/applications", ['consent' => false] + $apply)->assertUnprocessable();
        $this->native($token)->postJson("/api/v1/offers/{$offerId}/applications", ['profile_snapshot' => ['matricule' => 'X']] + $apply)
            ->assertUnprocessable()->assertJsonPath('error.code', 'FIELD_NOT_ALLOWED');
        $this->native($token)->postJson("/api/v1/offers/{$draftId}/applications", $apply)->assertUnprocessable()->assertJsonPath('error.code', 'OFFER_CLOSED');
        $applicationId = $this->native($token)->postJson("/api/v1/offers/{$offerId}/applications", $apply)->assertCreated()
            ->assertJsonPath('status', 'received')->json('application_id');
        $this->native($token)->postJson("/api/v1/offers/{$offerId}/applications", $apply)->assertStatus(409)->assertJsonPath('error.code', 'ALREADY_APPLIED');
        $this->native($token)->getJson("/api/v1/offers/{$offerId}")->assertOk()->assertJsonPath('my_application_id', $applicationId);

        // T-PRO-02 : le recruteur ne reçoit que les champs transmis ; T-PRO-03 : autre entreprise exclue.
        $this->webLogin($recruiterA, 'company', 'recruiter');
        $received = $this->web()->getJson('/api/v1/me/applications')->assertOk()->assertJsonCount(1, 'items')->json('items.0');
        $this->assertEqualsCanonicalizing(['headline' => 'Étudiante en data', 'skills' => ['SQL']], $received['profile_snapshot']);
        $this->assertStringContainsString('signature=', $received['cv']['url']);
        $this->assertStringNotContainsString('Awa', json_encode($received));
        $this->assertStringNotContainsString($studentUser->email, json_encode($received));

        $this->webLogin($recruiterB, 'company', 'recruiter');
        $this->web()->getJson('/api/v1/me/applications')->assertOk()->assertJsonCount(0, 'items');
        $this->web()->postJson("/api/v1/applications/{$applicationId}/events", ['status' => 'rejected'])->assertNotFound();
        $this->web()->getJson("/api/v1/offers/{$offerId}")->assertNotFound();

        $this->webLogin($recruiterA, 'company', 'recruiter');
        $this->web()->postJson("/api/v1/applications/{$applicationId}/events", ['status' => 'withdrawn'])->assertUnprocessable();
        $this->web()->postJson("/api/v1/applications/{$applicationId}/events", ['status' => 'interview', 'comment' => 'Entretien mardi'])
            ->assertOk()->assertJsonPath('status', 'interview');
        $this->web()->postJson("/api/v1/applications/{$applicationId}/events", ['status' => 'accepted'])->assertOk();
        $this->web()->getJson('/api/v1/offers')->assertOk()->assertJsonPath('items.0.applications_count', 1);

        $this->native($token)->postJson("/api/v1/applications/{$applicationId}/events", ['status' => 'withdrawn'])
            ->assertStatus(409)->assertJsonPath('error.code', 'APPLICATION_TERMINAL');
        $mine = $this->native($token)->getJson('/api/v1/me/applications')->assertOk()->json('items.0');
        $this->assertSame(['received', 'interview', 'accepted'], array_column($mine['events'], 'status'));
        $this->assertArrayNotHasKey('cv', $mine);

        // Entreprise suspendue : ses offres disparaissent de la liste étudiante.
        $this->webLogin($officer, 'central', 'career_officer');
        $this->web()->postJson("/api/v1/companies/{$companyA}/verification", ['decision' => 'suspend', 'reason' => 'Signalement'])->assertOk();
        $this->web()->postJson("/api/v1/offers/{$offerId}/status", ['status' => 'withdrawn'])->assertUnprocessable();
        $this->web()->postJson("/api/v1/offers/{$offerId}/status", ['status' => 'withdrawn', 'reason' => 'Offre frauduleuse'])->assertOk();
        $this->native($token)->getJson('/api/v1/offers')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_career_guides_published_only_for_students(): void
    {
        $officer = $this->user();
        $this->central($officer, 'career_officer');
        $studentUser = $this->user();
        $this->member($studentUser, $this->inst, 'student');

        $this->webLogin($officer, 'central', 'career_officer');
        $this->web()->postJson('/api/v1/career-guides', ['title' => 'Préparer un entretien', 'body' => 'Contenu', 'publish' => true])->assertCreated();
        $draft = $this->web()->postJson('/api/v1/career-guides', ['title' => 'Brouillon', 'body' => 'En cours'])->assertCreated()
            ->assertJsonPath('status', 'draft')->json('guide_id');
        $this->web()->getJson('/api/v1/career-guides')->assertOk()->assertJsonCount(2, 'items');

        $token = $this->nativeLogin($studentUser);
        $this->native($token)->getJson('/api/v1/career-guides')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'Préparer un entretien');
        $this->native($token)->postJson('/api/v1/career-guides', ['title' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->native($token)->postJson("/api/v1/career-guides/{$draft}/status", ['status' => 'published'])->assertForbidden();
    }
}
