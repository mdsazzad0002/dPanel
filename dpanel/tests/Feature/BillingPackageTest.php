<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateWhmcsRequest;
use App\Models\PackagePlan;
use App\Models\PanelSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPackageTest extends TestCase
{
    use RefreshDatabase;

    private const LIMITS = [
        'slug' => 'billing_ab12', 'name' => 'Basic', 'max_storage_mb' => 5120, 'max_mailboxes' => 5, 'max_websites' => 1, 'max_databases' => 2, 'max_bandwidth_gb' => 100,
        'max_emails_per_hour' => 50, 'max_emails_per_day' => 0, 'max_cpu_percent' => 100, 'max_memory_mb' => 512, 'max_processes' => 0,
        'enforcement_mode' => 'enforce', 'over_bandwidth_action' => 'notify',
    ];

    private function savePlan(array $changes = [])
    {
        return $this->withoutMiddleware(AuthenticateWhmcsRequest::class)->postJson('/api/whmcs/v1/plans/save', [...self::LIMITS, ...$changes]);
    }

    public function test_billing_makes_a_package_and_changes_it_for_its_accounts(): void
    {
        $this->savePlan()->assertOk()->assertJsonPath('plan.max_storage_mb', 5120);
        $plan = PackagePlan::query()->where('slug', 'billing_ab12')->sole();
        $this->assertTrue($plan->isManagedByBilling());
        $this->assertNull($plan->owner_user_id);
        $user = User::factory()->create(['package_id' => $plan->id]);
        $other = User::factory()->create(['disk_space_mb_limit' => 7]);

        $this->savePlan(['name' => 'Basic 2', 'max_storage_mb' => 9000])->assertOk()->assertJsonPath('plan.id', $plan->id);

        $this->assertSame('Basic 2', $plan->fresh()->name);
        $this->assertEquals(9000, $user->fresh()->disk_space_mb_limit);
        $this->assertEquals(7, $other->fresh()->disk_space_mb_limit);
    }

    public function test_billing_cannot_change_a_package_made_here(): void
    {
        foreach (['starter', 'billing-basic', 'billing_', 'billing_a-b'] as $slug) {
            $this->savePlan(['slug' => $slug])->assertStatus(422);
        }
        $this->savePlan(['max_storage_mb' => 0])->assertStatus(422);
    }

    public function test_the_signature_is_needed(): void
    {
        config(['whmcs.secret' => '']);
        $this->postJson('/api/whmcs/v1/plans/save', self::LIMITS)->assertStatus(503);
        $this->assertFalse(PackagePlan::query()->where('slug', 'billing_ab12')->exists());
    }

    public function test_the_panel_only_shows_what_billing_set(): void
    {
        $this->savePlan();
        $plan = PackagePlan::query()->where('slug', 'billing_ab12')->sole();
        $local = PackagePlan::query()->create([...self::LIMITS, 'id' => 'local', 'slug' => 'local-one', 'name' => 'Local']);
        Role::findOrCreate('admin');
        Role::findOrCreate('general');
        $customer = User::factory()->create(['package_id' => $plan->id]);
        $customer->assignRole('general');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = bin2hex(random_bytes(32));
        PanelSession::create([
            'user_id' => $admin->id, 'token_hash' => hash('sha256', $token), 'cookie_hash' => hash('sha256', 'test-cookie'), 'ip_address' => '127.0.0.1',
            'user_agent_hash' => hash('sha256', 'phpunit'), 'expires_at' => now()->addHour(), 'last_seen_at' => now(),
        ]);
        $this->actingAs($admin)->withSession(['panel_session_token' => $token]);

        $this->get("/dpt{$token}/packages/{$local->id}/edit")->assertOk();
        $this->get("/dpt{$token}/packages/{$plan->id}/edit")->assertForbidden();
        $this->patch("/dpt{$token}/packages/{$plan->id}", [...self::LIMITS, 'max_storage_mb' => 1])->assertForbidden();

        $input = ['name' => 'New name', 'email' => $customer->email, 'role' => 'general'];
        $this->patch("/dpt{$token}/users/manage/{$customer->id}", [...$input, 'package_id' => $local->id])->assertSessionHasErrors('package_id');
        $this->patch("/dpt{$token}/users/manage/{$customer->id}", [...$input, 'package_id' => $plan->id])->assertSessionHasNoErrors();
        $this->assertSame(['New name', $plan->id], [$customer->fresh()->name, $customer->fresh()->package_id]);
    }
}
