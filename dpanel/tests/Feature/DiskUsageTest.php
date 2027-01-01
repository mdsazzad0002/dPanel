<?php

namespace Tests\Feature;

use App\Models\AccountUsageSample;
use App\Models\Notification;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DiskUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dpanel.execution_api_base_url' => 'http://drust.test']);
    }

    /** @param array<string, int> $usage per system account */
    private function account(string $mode, array $usage, int $limitMb = 1000): User
    {
        $quota = [
            'max_storage_mb' => $limitMb, 'max_mailboxes' => 1, 'enforcement_mode' => $mode,
        ];
        $user = User::factory()->create();
        $user->setQuota($quota);
        foreach (array_keys($usage) as $owner) {
            Website::create([
                'id' => (string) Str::uuid(), 'domain' => "{$owner}.test", 'hostname' => "{$owner}.test",
                'project_root' => "/home/{$owner}", 'root_path' => "/home/{$owner}/public_html", 'site_owner' => $owner,
                'php_version' => '8.3', 'enable_ssl' => false, 'status' => 'live', 'type' => 'primary',
                'ssl_mode' => 'none', 'assigned_user_id' => $user->id,
            ]);
        }
        Http::fake(function ($request) use ($usage) {
            preg_match('#/accounts/([^/]+)/usage#', $request->url(), $m);

            return Http::response(['success' => true, 'disk_mb' => $usage[$m[1] ?? ''] ?? 0, 'disk_limit_level' => 'hard']);
        });

        return $user;
    }

    /** @return array<string, int> */
    private function limitsSent(): array
    {
        return Http::recorded(fn ($request) => $request->method() === 'PUT')
            ->mapWithKeys(fn ($pair) => [explode('/', $pair[0]->url())[4] => $pair[0]['disk_mb']])->all();
    }

    public function test_usage_is_summed_over_the_accounts_system_users_and_recorded(): void
    {
        $user = $this->account('report', ['shop' => 300, 'blog' => 200]);

        $this->artisan('accounts:disk-check')->assertSuccessful();

        $this->assertSame(500, AccountUsageSample::query()->where('user_id', $user->id)->value('disk_mb'));
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_the_panels_own_website_has_no_system_user_to_measure(): void
    {
        $user = $this->account('report', ['shop' => 300, 'panel' => 900]);
        Website::query()->where('site_owner', 'panel')->update(['project_root' => base_path()]);

        $this->artisan('accounts:disk-check')->assertSuccessful();

        $this->assertSame(300, AccountUsageSample::query()->where('user_id', $user->id)->value('disk_mb'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/accounts/panel/'));
    }

    public function test_an_account_without_a_quota_is_measured_but_never_limited(): void
    {
        $user = $this->account('report', ['shop' => 300]);
        $user->setQuota(null);

        $this->artisan('accounts:disk-check')->assertSuccessful();

        $this->assertSame(300, AccountUsageSample::query()->where('user_id', $user->id)->value('disk_mb'));
        $this->assertSame([], $this->limitsSent());
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_the_usage_page_lists_an_admins_own_websites_and_counts_ownerless_ones(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $admin = $this->account('report', ['shop' => 300]);
        $admin->setQuota(null);
        $admin->assignRole('admin');
        Website::create([
            'id' => (string) Str::uuid(), 'domain' => 'orphan.test', 'hostname' => 'orphan.test',
            'project_root' => '/home/orphan', 'root_path' => '/home/orphan/public_html', 'site_owner' => 'orphan',
            'php_version' => '8.3', 'enable_ssl' => false, 'status' => 'live', 'type' => 'primary', 'ssl_mode' => 'none',
        ]);
        $this->artisan('accounts:disk-check')->assertSuccessful();
        $session = str_repeat('a', 64);
        $this->withoutMiddleware(\App\Http\Middleware\EnsurePanelSessionIsValid::class)->withSession(['panel_session_token' => $session]);

        $this->actingAs($admin)->get(route('usage.index', ['token' => $session]))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('accounts.0.id', $admin->id)
                ->where('accounts.0.resources.0.used', 300)
                ->where('accounts.0.resources.0.limit', null)
                ->where('unassignedWebsites', 1));
    }

    public function test_report_mode_notifies_once_per_crossing_and_sets_no_limit(): void
    {
        $user = $this->account('report', ['shop' => 1200]);

        $this->artisan('accounts:disk-check')->assertSuccessful();
        $this->artisan('accounts:disk-check')->assertSuccessful();

        $this->assertSame(1, Notification::query()->where('type', 'disk_quota')->where('assigned_user_id', $user->id)->count());
        $this->assertSame(['shop' => 0], $this->limitsSent());
    }

    public function test_enforce_mode_lets_the_accounts_grow_only_by_what_is_left(): void
    {
        $this->account('enforce', ['shop' => 300, 'blog' => 200]);

        $this->artisan('accounts:disk-check')->assertSuccessful();

        // 500 MB left of 1000: each may take it, and the next check narrows it again.
        $this->assertSame(['shop' => 800, 'blog' => 700], $this->limitsSent());
    }

    public function test_enforce_mode_stops_writes_once_over(): void
    {
        $this->account('enforce', ['shop' => 1100]);

        $this->artisan('accounts:disk-check')->assertSuccessful();

        $this->assertSame(['shop' => 1100], $this->limitsSent());
    }

    public function test_new_quotas_default_to_report(): void
    {
        $quota = ['max_storage_mb' => 1, 'max_mailboxes' => 1];

        $user = User::factory()->create();
        $user->setQuota($quota);

        $this->assertSame('report', $user->quota->enforcement_mode);
    }
}
