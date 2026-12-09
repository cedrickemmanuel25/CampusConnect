<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\CentralAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CampusFixtures;
use Tests\TestCase;

class BootstrapCentralTest extends TestCase
{
    use CampusFixtures, DatabaseTransactions;

    public function test_bootstrap_only_for_vacant_sensitive_role(): void
    {
        $this->seedCatalog();
        $this->artisan('campus:bootstrap-central', ['email' => 'secu@exemple.ci', 'role' => 'central_commercial'])->assertExitCode(1);
        $this->artisan('campus:bootstrap-central', ['email' => 'secu@exemple.ci', 'role' => 'central_security'])->assertExitCode(1); // nom requis
        $this->artisan('campus:bootstrap-central', ['email' => 'secu@exemple.ci', 'role' => 'central_security', '--first-name' => 'Prénom', '--last-name' => 'Nom'])
            ->expectsQuestion('Mot de passe (12 caractères minimum)', 'motdepasse-solide')
            ->expectsQuestion('Confirmation', 'motdepasse-solide')
            ->assertExitCode(0);
        $user = User::query()->where('email', 'secu@exemple.ci')->firstOrFail();
        $this->assertSame(1, CentralAssignment::query()->where('user_id', $user->id)->count());
        $this->web()->postJson('/api/v1/auth/login', ['email' => 'secu@exemple.ci', 'password' => 'motdepasse-solide'])->assertOk();
        $contexts = $this->web()->getJson('/api/v1/auth/contexts')->assertOk()->json('contexts');
        $this->assertContains('central_security', array_column(array_column($contexts, 'role'), 'code'));
        $this->assertSame(1, AuditLog::query()->where('action', 'central_role.bootstrapped')->count());
        $this->artisan('campus:bootstrap-central', ['email' => 'autre@exemple.ci', 'role' => 'central_security'])->assertExitCode(1); // déjà attribué
    }
}
