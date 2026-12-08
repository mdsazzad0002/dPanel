<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateWhmcsRequest;
use App\Jobs\DeleteWebsiteJob;
use App\Models\DatabaseRequest;
use App\Models\PackagePlan;
use App\Models\User;
use App\Models\Website;
use App\Models\WhmcsAccount;
use App\Services\AccountSuspensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillingSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private PackagePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://panel.test', 'dpanel.panel_domain' => '']);
        Http::fake();
        Queue::fake();
        $this->admin = $this->user('admin', 'admin@example.com');
        $this->customer = $this->user('general', 'c@example.com');
        $this->plan = PackagePlan::query()->create(['id' => (string) Str::uuid(), 'slug' => 'billing_basic', 'name' => 'Basic', 'max_storage_mb' => 1000, 'max_mailboxes' => 1, 'max_websites' => 1, 'max_databases' => 1, 'max_bandwidth_gb' => 1]);
    }

    private function user(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function site(string $domain, array $values = []): Website
    {
        return Website::query()->create($values + ['id' => (string) Str::uuid(), 'domain' => $domain, 'type' => 'primary', 'root_path' => "/home/x/{$domain}", 'site_owner' => 'x', 'php_version' => '8.3', 'status' => 'live']);
    }

    private function api(string $path, array $data = []): TestResponse
    {
        return $this->withoutMiddleware(AuthenticateWhmcsRequest::class)->postJson("/api/whmcs/v1/{$path}", $data);
    }

    private function adopt(array $changes = []): TestResponse
    {
        return $this->api('account/adopt', $changes + ['user_id' => $this->customer->id, 'email' => 'c@example.com', 'external_id' => 'billing-1', 'plan_slug' => 'billing_basic']);
    }

    public function test_the_inventory_has_everything_but_administrators(): void
    {
        $main = $this->site('shop.test', ['assigned_user_id' => $this->customer->id]);
        $this->site('www.shop.test', ['type' => 'alias', 'parent_id' => $main->id]);
        $this->site('lost.test', ['type' => 'alias']);
        $this->site('panel.test');

        $this->api('inventory')->assertOk()
            ->assertJsonCount(1, 'accounts')->assertJsonPath('accounts.0.email', 'c@example.com')->assertJsonPath('accounts.0.websites', 1)->assertJsonPath('accounts.0.external_id', null)
            ->assertJsonCount(3, 'websites')
            ->assertJsonPath('websites.0.type', 'alias')->assertJsonPath('websites.1.protected', true)
            ->assertJsonPath('websites.2.aliases', ['www.shop.test'])->assertJsonPath('websites.2.protected', false)
            ->assertJsonPath('plans.0', ['slug' => 'billing_basic', 'name' => 'Basic', 'accounts' => 0]);
    }

    public function test_the_signature_is_needed(): void
    {
        config(['whmcs.secret' => '']);
        foreach (['inventory', 'account/adopt', 'account/close', 'website/owner', 'website/remove', 'plans/delete'] as $path) {
            $this->postJson("/api/whmcs/v1/{$path}")->assertStatus(503);
        }
    }

    public function test_an_account_is_taken_over_once(): void
    {
        $password = $this->customer->password;
        $this->adopt()->assertOk()->assertJsonPath('account.suspended', false);
        $this->adopt()->assertOk();
        $this->assertSame('billing-1', WhmcsAccount::query()->sole()->external_id);
        $this->assertSame(1, $this->customer->fresh()->quota->max_websites);
        $this->assertSame($password, $this->customer->fresh()->password);

        $this->adopt(['external_id' => 'billing-2'])->assertStatus(409);
        $other = $this->user('general', 'd@example.com');
        $this->adopt(['user_id' => $other->id, 'email' => 'd@example.com'])->assertStatus(409);
        $this->adopt(['user_id' => $other->id])->assertStatus(409);
        $this->adopt(['user_id' => $this->admin->id, 'email' => 'admin@example.com', 'external_id' => 'billing-3'])->assertStatus(409);
        $this->adopt(['plan_slug' => 'nothing'])->assertStatus(422);
    }

    public function test_a_suspended_account_stays_suspended_and_a_closed_one_opens(): void
    {
        app(AccountSuspensionService::class)->suspend($this->customer);
        $this->adopt()->assertOk()->assertJsonPath('account.suspended', true);
        $this->assertSame('suspended', WhmcsAccount::query()->sole()->status);

        WhmcsAccount::query()->delete();
        $this->api('account/close', ['user_id' => $this->customer->id, 'email' => 'c@example.com', 'external_id' => null])->assertOk();
        $this->assertNotNull($this->customer->fresh()->purge_after);
        $this->adopt()->assertOk()->assertJsonPath('account.suspended', false);
        $this->assertNull($this->customer->fresh()->purge_after);
        $this->assertSame('active', WhmcsAccount::query()->sole()->status);
    }

    public function test_an_account_is_not_closed_by_mistake(): void
    {
        $close = fn (array $changes = []) => $this->api('account/close', $changes + ['user_id' => $this->customer->id, 'email' => 'c@example.com', 'external_id' => null]);
        $close(['email' => 'x@example.com'])->assertStatus(409);
        $close(['user_id' => $this->admin->id, 'email' => 'admin@example.com'])->assertStatus(409);
        $site = $this->site('panel.test', ['assigned_user_id' => $this->customer->id]);
        $close()->assertStatus(409);
        $site->delete();
        $this->adopt()->assertOk();
        $close()->assertStatus(409);
        $this->assertFalse((bool) $this->customer->fresh()->is_suspended);
        $this->assertFalse((bool) $this->admin->fresh()->is_suspended);
    }

    public function test_a_website_goes_to_an_account_with_what_belongs_to_it(): void
    {
        $this->adopt()->assertOk();
        $main = $this->site('shop.test');
        $alias = $this->site('www.shop.test', ['type' => 'alias', 'parent_id' => $main->id]);
        $database = DatabaseRequest::query()->create(['id' => (string) Str::uuid(), 'domain' => 'shop.test', 'database_name' => 'shop', 'database_user' => 'shop', 'database_password' => 'x', 'status' => 'live']);
        $give = fn (Website $site) => $this->api('website/owner', ['website_id' => $site->id, 'domain' => $site->domain, 'user_id' => $this->customer->id]);

        $give($main)->assertOk();
        $give($main)->assertOk();
        foreach ([$main, $alias, $database] as $row) {
            $this->assertSame($this->customer->id, (int) $row->fresh()->assigned_user_id);
        }
        $sub = $this->site('blog.other.test', ['type' => 'subdomain', 'parent_id' => $this->site('other.test')->id]);
        $give($sub)->assertStatus(422);
        // The plan has one website.
        $second = $this->site('second.test');
        $give($second)->assertStatus(422);
        $this->assertNull($second->fresh()->assigned_user_id);
        $this->api('website/owner', ['website_id' => $second->id, 'domain' => 'second.test', 'user_id' => $this->admin->id])->assertStatus(422);
    }

    public function test_a_website_goes_to_the_trash_but_never_the_panels_own(): void
    {
        $panel = $this->site('panel.test');
        $shop = $this->site('shop.test');
        $remove = fn (Website $site, ?string $domain = null) => $this->api('website/remove', ['website_id' => $site->id, 'domain' => $domain ?? $site->domain]);

        $remove($panel)->assertStatus(409);
        $remove($shop, 'other.test')->assertStatus(409);
        Queue::assertNotPushed(DeleteWebsiteJob::class);
        $remove($shop)->assertOk()->assertJsonPath('queued', true);
        Queue::assertPushed(DeleteWebsiteJob::class, fn (DeleteWebsiteJob $job) => $job->websiteId === $shop->id && $job->toTrash && ! $job->dropDatabases);
    }

    public function test_a_package_in_use_stays(): void
    {
        $this->adopt()->assertOk();
        $this->api('plans/delete', ['slug' => 'billing_basic'])->assertStatus(409);
        $this->customer->update(['package_id' => null]);
        $this->api('plans/delete', ['slug' => 'billing_basic'])->assertOk();
        $this->api('plans/delete', ['slug' => 'billing_basic'])->assertOk();
        $this->assertSame(0, PackagePlan::query()->count());
    }
}
