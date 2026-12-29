<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePanelSessionIsValid;
use App\Models\User;
use App\Models\Website;
use App\Services\Filemanager\FilemanagerService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebTrashLogsTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    private string $session;

    private Website $website;

    private User $admin;

    /** @var list<string> */
    private array $deleted = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->session = str_repeat('a', 64);
        $this->withoutMiddleware(EnsurePanelSessionIsValid::class)->withSession(['panel_session_token' => $this->session]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->website = Website::create([
            'id' => (string) Str::uuid(), 'domain' => 'shop.test', 'hostname' => 'shop.test',
            'project_root' => '/home/shop', 'root_path' => '/home/shop/public_html', 'site_owner' => 'shop',
            'php_version' => '8.3', 'enable_ssl' => false, 'status' => 'live', 'type' => 'primary', 'ssl_mode' => 'none',
        ]);

        $files = $this->mock(FilemanagerService::class);
        $files->shouldReceive('calculateFolderSize')->andReturn(0);
        $files->shouldReceive('browseDirectory')->andReturnUsing(function (string $owner, string $base): array {
            $file = fn (string $name, int $size, string $type = 'file') => ['name' => $name, 'size' => $size, 'type' => $type];
            $items = str_ends_with($base, '/shop/public_html/storage/logs') ? [
                $file('small.log', 30 * self::MB), $file('laravel.log', 31 * self::MB), $file('worker.log', 90 * self::MB),
                $file('dump.sql', 90 * self::MB), $file('old.log', 90 * self::MB, 'dir'),
            ] : [];

            return ['items' => array_values(array_filter($items, fn (array $item) => ! in_array($base.'/'.$item['name'], $this->deleted, true)))];
        });
        $files->shouldReceive('deletePath')->andReturnUsing(function (string $owner, string $path): void {
            $this->deleted[] = $path;
        });
    }

    private function url(string $name): string
    {
        return route($name, ['token' => $this->session, 'id' => $this->website->id]);
    }

    public function test_only_log_files_over_30_mb_are_suggested_and_count_in_no_total(): void
    {
        $this->actingAs($this->admin)->getJson($this->url('web-trash.stats'))->assertOk()
            ->assertJsonPath('large_logs', [['name' => 'worker.log', 'size' => 90 * self::MB], ['name' => 'laravel.log', 'size' => 31 * self::MB]])
            ->assertJsonPath('total_size', 0);
    }

    public function test_only_chosen_and_suggested_logs_are_deleted(): void
    {
        $this->actingAs($this->admin)->deleteJson($this->url('web-trash.logs.destroy'), ['files' => ['laravel.log', 'small.log', 'dump.sql', '../../.env']])
            ->assertOk()->assertJsonPath('large_logs.0.name', 'worker.log')->assertJsonCount(1, 'large_logs');

        $this->assertCount(1, $this->deleted);
        $this->assertStringEndsWith('/shop/public_html/storage/logs/laravel.log', $this->deleted[0]);
    }

    public function test_clear_all_leaves_the_logs_alone(): void
    {
        $this->actingAs($this->admin)->deleteJson($this->url('web-trash.clear'), ['category' => 'all'])->assertOk()->assertJsonCount(2, 'large_logs');

        $this->assertSame([], $this->deleted);
    }

    public function test_a_customer_cannot_delete_logs_of_a_website_that_is_not_theirs(): void
    {
        $customer = User::factory()->create();
        $customer->assignRole('general');

        $response = $this->actingAs($customer)->deleteJson($this->url('web-trash.logs.destroy'), ['files' => ['laravel.log']]);

        $this->assertContains($response->status(), [403, 404]);
        $this->assertSame([], $this->deleted);
    }
}
