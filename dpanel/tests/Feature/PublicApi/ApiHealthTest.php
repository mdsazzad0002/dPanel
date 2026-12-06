<?php

namespace Tests\Feature\PublicApi;

use App\Support\ApiScopes;
use Illuminate\Support\Facades\Http;

/** `GET /api/v1/health`: the server's state for a billing system or a monitor. */
class ApiHealthTest extends PublicApiTestCase
{
    private function fakeOverview(array $services): void
    {
        config(['dpanel.execution_api_base_url' => 'http://drust.test']);
        Http::fake(['drust.test/system/overview*' => Http::response(['overview' => [
            'uptime_seconds' => 3600, 'cpu_cores' => 4, 'load' => [1.0, 0.5, 0.2],
            'memory' => ['total_kb' => 8 * 1024 * 1024, 'available_kb' => 6 * 1024 * 1024],
            'disk' => ['total_bytes' => 100 * 1024 ** 3, 'free_bytes' => 75 * 1024 ** 3],
            'services' => $services,
        ]])]);
    }

    public function test_it_reports_usage_and_leaves_out_services_that_are_not_installed(): void
    {
        $this->fakeOverview(['edge-gateway' => 'running', 'mariadb' => 'running', 'mysql' => 'not-installed']);

        $this->api($this->token($this->user('admin'), ['health:read']), 'GET', '/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.uptime_seconds', 3600)
            ->assertJsonPath('data.cpu_load_percent', 25)
            ->assertJsonPath('data.memory.used_mb', 2048)
            ->assertJsonPath('data.disk.used_gb', 25)
            ->assertJsonPath('data.services', ['edge-gateway' => 'running', 'mariadb' => 'running']);
    }

    public function test_a_stopped_service_makes_it_degraded(): void
    {
        $this->fakeOverview(['edge-gateway' => 'running', 'postfix' => 'down']);

        $this->api($this->token($this->user('admin'), ['health:read']), 'GET', '/health')
            ->assertOk()->assertJsonPath('data.status', 'degraded');
    }

    public function test_figures_are_null_not_zero_when_drust_does_not_answer(): void
    {
        config(['dpanel.execution_api_base_url' => 'http://drust.test']);
        Http::fake(['drust.test/*' => Http::response([], 500)]);

        $this->api($this->token($this->user('admin'), ['health:read']), 'GET', '/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.cpu_load_percent', null)
            ->assertJsonPath('data.memory', null)
            ->assertJsonPath('data.disk', null);
    }

    public function test_it_needs_the_scope_and_a_role_that_may_see_monitoring(): void
    {
        $this->api($this->token($this->user('admin'), ['websites:read']), 'GET', '/health')->assertForbidden();
        $customer = $this->user('general');
        $this->assertNotContains('health:read', ApiScopes::allowedFor($customer));
        $this->api($this->token($customer, ['health:read']), 'GET', '/health')->assertForbidden();
    }

    public function test_there_is_no_write_scope(): void
    {
        $this->assertContains('health:read', ApiScopes::all());
        $this->assertNotContains('health:write', ApiScopes::all());
    }
}
