<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateWhmcsRequest;
use App\Models\PanelSession;
use App\Models\User;
use App\Support\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Every user has their own permissions; a billing plan sets the most its customers can have. */
class UserPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTA = [
        'max_storage_mb' => 2048, 'max_mailboxes' => 3, 'max_websites' => 2, 'max_databases' => 1, 'max_bandwidth_gb' => 0,
        'max_emails_per_hour' => 0, 'max_emails_per_day' => 0, 'max_cpu_percent' => 0, 'max_memory_mb' => 0, 'max_processes' => 0,
        'enforcement_mode' => 'report', 'over_bandwidth_action' => 'notify',
    ];

    private function user(string $role, ?User $reseller = null): User
    {
        $user = User::factory()->create(['reseller_id' => $reseller?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function actAs(User $actor): string
    {
        $token = bin2hex(random_bytes(32));
        PanelSession::create([
            'user_id' => $actor->id, 'token_hash' => hash('sha256', $token), 'cookie_hash' => hash('sha256', 'test-cookie'), 'ip_address' => '127.0.0.1',
            'user_agent_hash' => hash('sha256', 'phpunit'), 'expires_at' => now()->addHour(), 'last_seen_at' => now(),
        ]);
        $this->actingAs($actor->fresh())->withSession(['panel_session_token' => $token]);

        return "/dpt{$token}";
    }

    /** @return array<string, mixed> */
    private function input(User $user, array $changes = []): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'quota' => [...self::QUOTA, 'allow_forwarding' => true, 'allow_aliases' => false], ...$changes];
    }

    private function billing(string $path, array $data)
    {
        return $this->withoutMiddleware(AuthenticateWhmcsRequest::class)->postJson("/api/whmcs/v1/{$path}", $data);
    }

    public function test_two_customers_have_different_permissions_and_the_pages_follow(): void
    {
        $one = $this->user('general');
        $two = $this->user('general');
        $url = $this->actAs($this->user('admin'));
        $this->patch("{$url}/users/manage/{$one->id}", $this->input($one, ['permissions' => ['manage_dns']]))->assertSessionHasNoErrors();

        $this->assertSame(['manage_dns'], $one->fresh()->allPermissionNames());
        $this->assertSame(RolePermissions::forRole('general'), $two->fresh()->allPermissionNames());

        $url = $this->actAs($one);
        $this->get("{$url}/dns/zones")->assertOk();
        foreach (['websites/list', 'databases/list', 'emails/list', 'trash-backups', 'integrations/github'] as $page) {
            $this->get("{$url}/{$page}")->assertForbidden();
        }
        $url = $this->actAs($two);
        $this->get("{$url}/databases/list")->assertOk();
    }

    public function test_website_tools_have_their_own_permission(): void
    {
        $user = $this->user('general');
        $user->setPermissions(['manage_websites']);
        $url = $this->actAs($user);
        foreach (['filemanager', 'cron-jobs', 'git', 'terminal', 'redis-cache'] as $tool) {
            $this->get("{$url}/websites/5/{$tool}")->assertForbidden();
        }
        $this->post("{$url}/websites/5/terminal", ['command' => 'id'])->assertForbidden();

        $user->setPermissions(['manage_websites', 'use_terminal']);
        $this->assertTrue(RolePermissions::mayOpen($user, 'websites.terminal.execute'));
        $this->assertFalse(RolePermissions::mayOpen($user, 'websites.filemanager'));
        $this->assertContains('websites.git', RolePermissions::closedRoutes($user));
    }

    public function test_the_role_alone_does_not_let_a_reseller_in(): void
    {
        $reseller = $this->user('reseller');
        $url = $this->actAs($reseller);
        $this->get("{$url}/users/manage")->assertOk();

        $reseller->setPermissions(['manage_dns']);
        $url = $this->actAs($reseller);
        foreach (['users/manage', 'websites/list', 'monitoring', 'migrations'] as $page) {
            $this->get("{$url}/{$page}")->assertForbidden();
        }
    }

    public function test_a_reseller_gives_no_more_than_they_have(): void
    {
        $reseller = $this->user('reseller');
        $reseller->setPermissions(['manage_users', 'manage_dns', 'manage_websites']);
        $customer = $this->user('general', $reseller);
        $customer->setPermissions(['manage_dns', 'manage_email']);
        $url = $this->actAs($reseller).'/users/manage';

        $this->patch("{$url}/{$customer->id}", $this->input($customer, ['permissions' => ['manage_databases']]))->assertSessionHasErrors('permissions.0');
        // An admin gave the email permission: it may stay.
        $this->patch("{$url}/{$customer->id}", $this->input($customer, ['permissions' => ['manage_websites', 'manage_email']]))->assertSessionHasNoErrors();
        $this->assertSame(['manage_websites', 'manage_email'], $customer->fresh()->allPermissionNames());

        $this->post($url, ['name' => 'N', 'email' => 'n@example.com', 'password' => 'Str0ng-Pass-9!x', 'password_confirmation' => 'Str0ng-Pass-9!x', 'role' => 'general',
            'quota' => [...self::QUOTA, 'allow_forwarding' => true, 'allow_aliases' => false]])->assertSessionHasNoErrors();
        $this->assertSame(['manage_websites', 'manage_dns'], User::query()->where('email', 'n@example.com')->sole()->allPermissionNames());
    }

    public function test_a_billing_plan_is_the_most_its_customer_can_have(): void
    {
        $plan = [...self::QUOTA, 'slug' => 'billing_a1', 'name' => 'A', 'role' => 'general', 'permissions' => ['manage_websites', 'manage_dns', 'manage_email']];
        $this->billing('plans/save', [...$plan, 'permissions' => ['manage_servers']])->assertStatus(422);
        $this->billing('plans/save', [...$plan, 'role' => 'admin'])->assertStatus(422);
        $this->billing('plans/save', $plan)->assertOk();
        $this->billing('provision', ['external_id' => 's1', 'name' => 'C', 'email' => 'c@example.com', 'plan_slug' => 'billing_a1'])->assertOk();
        $customer = User::query()->where('email', 'c@example.com')->sole();
        $this->assertSame(['manage_websites', 'manage_dns', 'manage_email'], $customer->allPermissionNames());

        $url = $this->actAs($this->user('admin')).'/users/manage';
        $input = $this->input($customer, ['quota' => null]);
        $this->patch("{$url}/{$customer->id}", [...$input, 'permissions' => ['manage_databases']])->assertSessionHasErrors('permissions.0');
        $this->patch("{$url}/{$customer->id}", [...$input, 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->patch("{$url}/{$customer->id}", [...$input, 'permissions' => ['manage_websites', 'manage_dns']])->assertSessionHasNoErrors();

        // The plan grows: the customer follows, without what was taken away here.
        $this->billing('plans/save', [...$plan, 'permissions' => [...$plan['permissions'], 'manage_backups']])->assertOk();
        $this->assertSame(['manage_websites', 'manage_dns', 'manage_backups'], $customer->fresh()->allPermissionNames());

        $this->billing('plans/save', [...$plan, 'slug' => 'billing_r1', 'name' => 'R', 'role' => 'reseller', 'permissions' => ['manage_users', 'manage_dns']])->assertOk();
        $this->billing('account/change-plan', ['external_id' => 's1', 'plan_slug' => 'billing_r1'])->assertOk();
        $this->assertSame(['reseller', ['manage_dns', 'manage_users']], [$customer->fresh()->role, $customer->fresh()->allPermissionNames()]);

        // A plan that does not decide takes the reseller account back.
        $this->billing('plans/save', [...self::QUOTA, 'slug' => 'billing_old', 'name' => 'Old'])->assertOk();
        $this->billing('account/change-plan', ['external_id' => 's1', 'plan_slug' => 'billing_old'])->assertOk();
        $this->assertSame(['general', RolePermissions::forRole('general')], [$customer->fresh()->role, $customer->fresh()->allPermissionNames()]);
    }

    public function test_a_plan_may_give_nothing(): void
    {
        $this->billing('plans/save', [...self::QUOTA, 'slug' => 'billing_a1', 'name' => 'A', 'role' => 'general', 'permissions' => []])->assertOk();
        $this->billing('provision', ['external_id' => 's1', 'name' => 'C', 'email' => 'c@example.com', 'plan_slug' => 'billing_a1'])->assertOk();
        $this->assertSame([], User::query()->where('email', 'c@example.com')->sole()->allPermissionNames());
    }

    public function test_the_upgrade_keeps_what_a_changed_role_allowed(): void
    {
        $migration = require database_path('migrations/2026_12_08_000002_add_permissions_to_users.php');
        $general = $this->user('general');
        $reseller = $this->user('reseller');
        $migration->down();
        DB::table('roles')->updateOrInsert(['name' => 'general'], ['permissions_csv' => 'view_dashboard,manage_websites,manage_dns']);
        DB::table('roles')->updateOrInsert(['name' => 'reseller'], ['permissions_csv' => 'manage_websites,view_security_center']);

        $migration->up();

        $this->assertSame(['manage_websites', 'use_terminal', 'manage_dns'], $general->fresh()->allPermissionNames());
        $this->assertSame([...RolePermissions::forRole('reseller'), 'view_security_center'], $reseller->fresh()->allPermissionNames());
    }
}
