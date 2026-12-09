<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_api_and_database_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonPath('api_version', 'v1');
    }

    public function test_cors_allows_the_web_frontend_with_credentials(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/health')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_unknown_api_route_returns_json_not_html(): void
    {
        $this->get('/api/v1/route-inexistante')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_maintenance_mode_is_reported_as_maintenance(): void
    {
        // Pilote « cache » en mémoire : n'écrit pas storage/framework/down (serveur de dev intact).
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->app->maintenanceMode()->activate(['retry' => 60]);

        try {
            $this->getJson('/api/v1/health')
                ->assertStatus(503)
                ->assertJsonPath('error.code', 'MAINTENANCE');
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }

        $this->getJson('/api/v1/health')->assertOk();
    }
}
