<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateWhmcsRequest;
use App\Models\AccountUsageSample;
use App\Models\PackagePlan;
use App\Models\PanelSession;
use App\Models\SiteShare;
use App\Models\User;
use App\Models\Website;
use App\Support\UserAccessCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SiteShareTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $friend;

    private Website $site;

    private Website $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->owner = $this->user('general', 'owner@example.com');
        $this->friend = $this->user('general', 'friend@example.com');
        $this->site = $this->site('shop.test', 'shop', $this->owner);
        $this->other = $this->site('private.test', 'private', $this->owner);
    }

    private function user(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function site(string $domain, string $system, ?User $owner): Website
    {
        return Website::query()->create(['id' => (string) Str::uuid(), 'domain' => $domain, 'type' => 'primary', 'root_path' => "/home/{$system}/public_html", 'site_owner' => $system, 'php_version' => '8.3', 'status' => 'live', 'assigned_user_id' => $owner?->id]);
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

    private function share(array $permissions, ?User $with = null): SiteShare
    {
        return SiteShare::query()->create(['owner_id' => $this->owner->id, 'user_id' => ($with ?? $this->friend)->id, 'systems' => ['shop'], 'permissions' => $permissions]);
    }

    public function test_only_the_shared_website_and_the_allowed_tools_open(): void
    {
        $url = $this->actAs($this->friend);
        $this->get("{$url}/websites/{$this->site->id}/cron-jobs")->assertNotFound();

        $this->share(['manage_cron_jobs']);
        $url = $this->actAs($this->friend);
        $this->get("{$url}/websites/{$this->site->id}/cron-jobs")->assertOk()->assertDontSee('wordpress_sso_secret');
        foreach (['filemanager', 'ssl', 'git', 'terminal', 'logs', 'redis-cache', 'edge-cache', 'import', 'quick-export', 'ip', 'ssh-key', 'push-to-live', 'alias-api'] as $page) {
            $url = $this->actAs($this->friend);
            $this->assertContains($this->get("{$url}/websites/{$this->site->id}/{$page}")->status(), [403, 404], $page);
        }
        $url = $this->actAs($this->friend);
        $this->get("{$url}/websites/{$this->other->id}/cron-jobs")->assertNotFound();
        $url = $this->actAs($this->friend);
        $this->delete("{$url}/websites/{$this->site->id}")->assertNotFound();
        $url = $this->actAs($this->friend);
        $this->get("{$url}/websites/{$this->site->id}/manage")->assertRedirect("{$url}/shared-access");
        $this->assertNotNull($this->site->fresh());
        $this->assertNull(User::find($this->friend->id)->sharedSiteId());
    }

    public function test_access_ends_with_the_owner(): void
    {
        $this->share(['manage_cron_jobs']);
        $open = function (): int {
            $url = $this->actAs($this->friend);

            return $this->get("{$url}/websites/{$this->site->id}/cron-jobs")->status();
        };
        $this->assertSame(200, $open());
        $this->owner->update(['is_suspended' => true]);
        $this->assertSame(404, $open());
        $this->owner->update(['is_suspended' => false]);
        $this->owner->setPermissions(['manage_websites']);
        $this->assertSame(404, $open());
        $this->owner->update(['permissions' => null]);
        $this->assertSame(200, $open());
        // Somebody else's website came to the same system account.
        $stranger = $this->site('stranger.test', 'shop', $this->friend);
        $this->assertSame(404, $open());
        $stranger->delete();
        $this->site->update(['assigned_user_id' => null]);
        $this->assertSame(404, $open());
    }

    public function test_an_owner_makes_a_login_that_has_nothing_of_its_own(): void
    {
        $url = $this->actAs($this->owner);
        $input = ['email' => 'helper@example.com', 'name' => 'Helper', 'password' => 'Str0ng-Pass-9!x', 'password_confirmation' => 'Str0ng-Pass-9!x', 'systems' => ['shop'], 'permissions' => ['manage_cron_jobs']];
        $this->post("{$url}/shared-access", ['systems' => ['nope']] + $input)->assertSessionHasErrors('systems.0');
        $this->post("{$url}/shared-access", ['permissions' => ['manage_databases']] + $input)->assertSessionHasErrors('permissions.0');
        $this->post("{$url}/shared-access", $input)->assertSessionHasNoErrors();

        $helper = User::query()->where('email', 'helper@example.com')->sole();
        $this->assertSame([true, [], 0], [$helper->is_helper, $helper->allPermissionNames(), $helper->quota->max_websites]);

        $url = $this->actAs($helper);
        $this->get("{$url}/websites/{$this->site->id}/cron-jobs")->assertOk();
        $this->assertSame([], UserAccessCache::get($helper->fresh())['permissions']);
        $url = $this->actAs($helper);
        $this->get("{$url}/dashboard")->assertOk();
        $this->get("{$url}/shared-access")->assertOk()->assertSee('shop.test')->assertDontSee('private.test');
        foreach (['websites/list', 'websites/create', 'databases/list', 'emails/list'] as $page) {
            $this->get("{$url}/{$page}")->assertForbidden();
        }
        $this->post("{$url}/shared-access", $input)->assertForbidden();

        $url = $this->actAs($this->owner);
        $this->delete("{$url}/shared-access/".SiteShare::query()->value('id'))->assertSessionHasNoErrors();
        $this->assertNull($helper->fresh());
    }

    public function test_an_account_that_exists_is_used_and_kept(): void
    {
        $this->user('admin', 'admin@example.com');
        $url = $this->actAs($this->owner);
        $input = ['email' => 'friend@example.com', 'systems' => ['shop'], 'permissions' => ['manage_ssl']];
        foreach (['admin@example.com', 'owner@example.com'] as $email) {
            $this->post("{$url}/shared-access", ['email' => $email] + $input)->assertSessionHasErrors('email');
        }
        $password = $this->friend->password;
        $this->post("{$url}/shared-access", $input + ['name' => 'X', 'password' => 'Other-Pass-9!x', 'password_confirmation' => 'Other-Pass-9!x'])->assertSessionHasNoErrors();
        $this->post("{$url}/shared-access", $input)->assertSessionHasErrors('email');
        $this->assertSame($password, $this->friend->fresh()->password);

        $share = SiteShare::query()->sole();
        $url = $this->actAs($this->friend);
        $this->patch("{$url}/shared-access/{$share->id}", $input)->assertNotFound();
        $this->delete("{$url}/shared-access/{$share->id}")->assertNotFound();
        $url = $this->actAs($this->owner);
        $this->delete("{$url}/shared-access/{$share->id}");
        $this->assertNotNull($this->friend->fresh());
    }

    public function test_a_helper_who_buys_hosting_keeps_one_account_but_not_the_password(): void
    {
        $this->friend->forceFill(['is_helper' => true, 'permissions' => [], 'password' => Hash::make('known')])->save();
        $this->share(['manage_ssl']);
        PackagePlan::query()->create(['id' => (string) Str::uuid(), 'slug' => 'billing_basic', 'name' => 'Basic', 'max_storage_mb' => 1000, 'max_mailboxes' => 1, 'max_websites' => 2, 'max_databases' => 1, 'max_bandwidth_gb' => 1]);
        $api = fn (string $path, array $data = []) => $this->withoutMiddleware(AuthenticateWhmcsRequest::class)->postJson("/api/whmcs/v1/{$path}", $data);
        $api('inventory')->assertOk()->assertJsonMissing(['email' => 'friend@example.com']);

        $api('provision', ['external_id' => 'svc-1', 'name' => 'F', 'email' => 'friend@example.com', 'plan_slug' => 'billing_basic'])->assertOk()->assertJsonPath('account.user_id', $this->friend->id);
        $friend = $this->friend->fresh();
        $this->assertFalse($friend->is_helper);
        $this->assertFalse(Hash::check('known', $friend->password));
        $this->assertSame(2, $friend->quota->max_websites);
        $this->assertContains('manage_websites', $friend->allPermissionNames());
        $this->assertSame(1, SiteShare::query()->count());
        $api('provision', ['external_id' => 'svc-2', 'name' => 'O', 'email' => 'owner@example.com', 'plan_slug' => 'billing_basic'])->assertStatus(409);

        AccountUsageSample::query()->create(['user_id' => $friend->id, 'disk_mb' => 250, 'sampled_at' => now()]);
        $this->site('mine.test', 'mine', $friend);
        $usage = $api('usage', ['external_ids' => ['svc-1']])->assertOk()->assertJsonCount(1, 'accounts')->json('accounts.0');
        $rows = array_column($usage['resources'], null, 'key');
        $this->assertSame([250, 1000, 25], [$rows['disk']['used'], $rows['disk']['limit'], $rows['disk']['percent']]);
        $this->assertSame([1, 2], [$rows['websites']['used'], $rows['websites']['limit']]);
        $this->assertNotNull($usage['sampled_at']);
        $api('usage', ['external_ids' => []])->assertOk()->assertJsonCount(0, 'accounts');
    }

    public function test_an_admin_or_reseller_is_sent_to_the_dashboard(): void
    {
        foreach (['admin', 'reseller'] as $role) {
            $url = $this->actAs($this->user($role, "{$role}@example.test"));
            $this->get("{$url}/shared-access")->assertRedirect("{$url}/dashboard")->assertSessionHas('error');
            $this->post("{$url}/shared-access", ['email' => 'x@example.test'])->assertForbidden();
        }
    }
}
