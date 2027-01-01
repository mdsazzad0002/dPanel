<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePanelSessionIsValid;
use App\Models\User;
use App\Models\Website;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DiskUsageDetailsTest extends TestCase
{
    use RefreshDatabase;

    private string $session;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dpanel.execution_api_base_url' => 'http://drust.test', 'cache.default' => 'array']);
        $this->seed(RolePermissionSeeder::class);
        $this->session = str_repeat('a', 64);
        $this->withoutVite();
        $this->withoutMiddleware(EnsurePanelSessionIsValid::class)->withSession(['panel_session_token' => $this->session]);
    }

    private function customer(string $owner): User
    {
        $user = User::factory()->create();
        $user->assignRole('general');
        Website::create([
            'id' => (string) Str::uuid(), 'domain' => "{$owner}.test", 'hostname' => "{$owner}.test",
            'project_root' => "/home/{$owner}", 'root_path' => "/home/{$owner}/public_html", 'site_owner' => $owner,
            'php_version' => '8.3', 'enable_ssl' => false, 'status' => 'live', 'type' => 'primary',
            'ssl_mode' => 'none', 'assigned_user_id' => $user->id,
        ]);

        return $user;
    }

    private function drustAnswers(): void
    {
        Http::fake(['drust.test/*' => Http::response(['success' => true, 'details' => [
            'bytes' => 3000, 'files' => 2, 'complete' => true,
            'entries' => [['name' => 'public_html', 'is_dir' => true, 'bytes' => 3000, 'files' => 2, 'modified_at' => 1]],
            'hidden_entries' => 0, 'hidden_bytes' => 0,
            'largest_files' => [['path' => 'public_html/a.log', 'bytes' => 2000, 'modified_at' => 1]],
        ]])]);
    }

    private function folder(User $user, string $owner, array $query = []): string
    {
        return route('usage.disk.folder', ['token' => $this->session, 'id' => $user->id, 'owner' => $owner, ...$query]);
    }

    public function test_the_page_lists_the_accounts_homes_with_their_websites(): void
    {
        $user = $this->customer('shop');

        $this->actingAs($user)->get(route('usage.disk', ['token' => $this->session, 'id' => $user->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Usage/Disk')
                ->where('account.id', $user->id)
                ->where('disk.key', 'disk')
                ->where('owners.0.name', 'shop')
                ->where('owners.0.websites.0.domain', 'shop.test'));
    }

    public function test_a_folder_is_measured_once_until_it_is_refreshed(): void
    {
        $user = $this->customer('shop');
        $this->drustAnswers();
        $this->actingAs($user);

        $this->getJson($this->folder($user, 'shop', ['path' => 'public_html']))->assertOk()
            ->assertJsonPath('path', 'public_html')->assertJsonPath('entries.0.bytes', 3000);
        $this->getJson($this->folder($user, 'shop', ['path' => 'public_html']))->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'http://drust.test/accounts/shop/usage/details?path=public_html');

        $this->getJson($this->folder($user, 'shop', ['path' => 'public_html', 'refresh' => 1]))->assertOk();
        Http::assertSentCount(2);
    }

    public function test_a_customer_sees_neither_another_account_nor_a_home_that_is_not_theirs(): void
    {
        $user = $this->customer('shop');
        $other = $this->customer('blog');
        $this->drustAnswers();
        $this->actingAs($user);

        $this->get(route('usage.disk', ['token' => $this->session, 'id' => $other->id]))->assertNotFound();
        $this->getJson($this->folder($other, 'blog'))->assertNotFound();
        $this->getJson($this->folder($user, 'blog'))->assertNotFound();
        $this->getJson($this->folder($user, 'shop', ['path' => '../blog']))->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_only_an_admins_own_page_opens_the_homes_of_ownerless_websites(): void
    {
        $customer = $this->customer('shop');
        $this->customer('orphan');
        Website::query()->where('site_owner', 'orphan')->update(['assigned_user_id' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->drustAnswers();

        $page = fn (User $user) => route('usage.disk', ['token' => $this->session, 'id' => $user->id]);
        $this->actingAs($customer)->getJson($this->folder($customer, 'orphan'))->assertNotFound();

        // An admin with no website or quota of their own has no row, so give this one a website.
        Website::query()->where('site_owner', 'shop')->first()->replicate()->fill([
            'id' => (string) Str::uuid(), 'domain' => 'admin.test', 'hostname' => 'admin.test', 'site_owner' => 'adminsite', 'assigned_user_id' => $admin->id,
        ])->save();
        $this->actingAs($admin)->get($page($admin))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('owners', 2)->where('owners.0.name', 'adminsite')->where('owners.1.name', 'orphan')->where('owners.1.websites.0.domain', 'orphan.test'));
        $this->getJson($this->folder($admin, 'orphan'))->assertOk();
        $this->get($page($customer))->assertInertia(fn (AssertableInertia $page) => $page->has('owners', 1));
    }

    public function test_a_website_opens_its_own_storage_from_the_manage_page(): void
    {
        $user = $this->customer('shop');
        $other = $this->customer('blog');
        $site = Website::query()->where('site_owner', 'shop')->first();
        $sub = $site->replicate()->fill(['id' => (string) Str::uuid(), 'domain' => 'app.shop.test', 'hostname' => 'app.shop.test', 'type' => 'subdomain',
            'root_path' => \App\Services\PathService::siteHome('shop').'/app']);
        $sub->save();
        $this->drustAnswers();
        $url = fn (string $name, Website $website, array $query = []) => route($name, ['token' => $this->session, 'id' => $website->id, ...$query]);
        $this->actingAs($user);

        $this->get($url('websites.storage.index', $site))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Usage/Disk')
            ->where('website.domain', 'shop.test')->has('owners', 1)->where('owners.0.name', 'shop')->where('owners.0.path', ''));
        $this->get($url('websites.storage.index', $sub))->assertInertia(fn (AssertableInertia $page) => $page->where('owners.0.path', 'app'));
        $this->getJson($url('websites.storage.folder', $sub, ['path' => 'app']))->assertOk()->assertJsonPath('path', 'app');
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), '/usage/details')));

        $site->update(['root_path' => \App\Services\PathService::siteHome('shop').'/public_html']);
        $this->getJson($url('websites.storage.folder', $site, ['scope' => 'site']))->assertOk()->assertJsonPath('path', 'public_html');
        $this->getJson($url('websites.storage.folder', $site))->assertOk()->assertJsonPath('path', '');
        $site->update(['root_path' => '/srv/elsewhere']);
        $this->getJson($url('websites.storage.folder', $site, ['scope' => 'site']))->assertStatus(422);

        $foreign = Website::query()->where('assigned_user_id', $other->id)->first();
        $this->assertContains($this->get($url('websites.storage.index', $foreign))->status(), [403, 404]);
        $this->assertContains($this->getJson($url('websites.storage.folder', $foreign))->status(), [403, 404]);

        $site->update(['project_root' => base_path()]);
        $this->get($url('websites.storage.index', $site))->assertNotFound();
        $this->assertCount(3, Http::recorded(fn ($request) => str_contains($request->url(), '/usage/details')));
    }

    public function test_a_drust_without_the_endpoint_is_named_as_the_cause(): void
    {
        $user = $this->customer('shop');
        Http::fake(['drust.test/*' => Http::response('', 404)]);

        $response = $this->actingAs($user)->getJson($this->folder($user, 'shop'))->assertStatus(502);

        $this->assertStringContainsString('too old', $response->json('message'));
    }
}
