<?php

namespace Tests\Feature;

use App\Models\PackagePlan;
use App\Models\PanelSession;
use App\Models\Role;
use App\Models\User;
use App\Models\UserQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Limits are set per user in the panel; a billing customer's only by billing. */
class UserQuotaTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTA = [
        'max_storage_mb' => 2048, 'max_mailboxes' => 3, 'max_websites' => 2, 'max_databases' => 0, 'max_bandwidth_gb' => 0,
        'max_emails_per_hour' => 200, 'max_emails_per_day' => 1000, 'max_cpu_percent' => 150, 'max_memory_mb' => 1024, 'max_processes' => 300,
        'enforcement_mode' => 'enforce', 'over_bandwidth_action' => 'block', 'allow_forwarding' => false, 'allow_aliases' => true,
    ];

    private function actAs(string $role): string
    {
        $actor = User::factory()->create();
        Role::findOrCreate($role);
        $actor->assignRole($role);
        $token = bin2hex(random_bytes(32));
        PanelSession::create([
            'user_id' => $actor->id, 'token_hash' => hash('sha256', $token), 'cookie_hash' => hash('sha256', 'test-cookie'), 'ip_address' => '127.0.0.1',
            'user_agent_hash' => hash('sha256', 'phpunit'), 'expires_at' => now()->addHour(), 'last_seen_at' => now(),
        ]);
        $this->actingAs($actor)->withSession(['panel_session_token' => $token]);

        return "/dpt{$token}/users/manage";
    }

    /** @return array<string, mixed> */
    private function input(array $changes = []): array
    {
        return ['name' => 'C', 'email' => 'c@example.com', 'password' => 'Str0ng-Pass-9!x', 'password_confirmation' => 'Str0ng-Pass-9!x', 'role' => 'general', ...$changes];
    }

    public function test_a_customer_is_made_with_a_quota_and_it_can_be_changed(): void
    {
        $url = $this->actAs('admin');
        $this->post($url, $this->input())->assertSessionHasErrors('quota');
        $this->post($url, $this->input(['quota' => [...self::QUOTA, 'max_storage_mb' => 0]]))->assertSessionHasErrors('quota.max_storage_mb');
        $this->assertFalse(User::query()->where('email', 'c@example.com')->exists());

        $this->post($url, $this->input(['quota' => self::QUOTA]))->assertSessionHasNoErrors();
        $user = User::query()->where('email', 'c@example.com')->sole();
        $this->assertEquals(self::QUOTA, $user->quota->only(UserQuota::LIMITS));

        $this->patch("{$url}/{$user->id}", $this->input(['quota' => [...self::QUOTA, 'max_websites' => 9]]))->assertSessionHasNoErrors();
        $this->assertSame(9, $user->fresh()->quota->max_websites);
        $this->assertSame(1, UserQuota::query()->count());

        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('users.data.0.quota.max_websites', 9)->where('users.data.0.managed_by_billing', false)->etc());
    }

    public function test_a_reseller_may_have_no_limits(): void
    {
        $url = $this->actAs('admin');
        $this->post($url, $this->input(['role' => 'reseller', 'quota' => null]))->assertSessionHasNoErrors();
        $this->assertNull(User::query()->where('email', 'c@example.com')->sole()->quota);
    }

    public function test_a_reseller_sets_the_quota_of_their_own_customers_only(): void
    {
        $stranger = User::factory()->create();
        $stranger->assignRole('general');
        $url = $this->actAs('reseller');

        $this->post($url, $this->input(['quota' => self::QUOTA]))->assertSessionHasNoErrors();
        $this->assertSame(2, User::query()->where('email', 'c@example.com')->sole()->quota->max_websites);
        $this->patch("{$url}/{$stranger->id}", $this->input(['quota' => self::QUOTA]))->assertForbidden();
        $this->assertNull($stranger->fresh()->quota);
    }

    public function test_the_quota_of_a_billing_customer_cannot_be_changed_here(): void
    {
        $plan = PackagePlan::query()->create([...self::QUOTA, 'id' => 'p1', 'slug' => 'billing_ab12', 'name' => 'Basic']);
        $customer = User::factory()->create(['email' => 'c@example.com']);
        $customer->assignRole('general');
        $plan->applyTo($customer);
        $url = $this->actAs('admin');

        $this->patch("{$url}/{$customer->id}", $this->input(['quota' => [...self::QUOTA, 'max_websites' => 99]]))->assertSessionHasErrors('quota');
        $this->patch("{$url}/{$customer->id}", $this->input(['name' => 'New name', 'quota' => null]))->assertSessionHasNoErrors();

        $this->assertSame(['New name', 2], [$customer->fresh()->name, $customer->fresh()->quota->max_websites]);
        $this->assertSame($plan->id, $customer->fresh()->package_id);
    }

    public function test_the_upgrade_keeps_every_accounts_limits(): void
    {
        $migration = require database_path('migrations/2026_12_08_000001_create_user_quotas_table.php');
        $migration->down();
        PackagePlan::query()->create([...self::QUOTA, 'id' => 'p1', 'slug' => 'starter', 'name' => 'Starter']);
        $packaged = User::factory()->create(['package_id' => 'p1']);
        $free = User::factory()->create();
        DB::table('roles')->insert(['name' => 'helper', 'permissions_csv' => 'manage_users,manage_packages,manage_dns']);

        $migration->up();

        $this->assertEquals(self::QUOTA, $packaged->fresh()->quota->only(UserQuota::LIMITS));
        $this->assertNull($free->fresh()->quota);
        $this->assertSame('manage_users,manage_dns', DB::table('roles')->where('name', 'helper')->value('permissions_csv'));
    }
}
