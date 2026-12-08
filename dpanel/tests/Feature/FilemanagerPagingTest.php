<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePanelSessionIsValid;
use App\Models\User;
use App\Models\Website;
use App\Services\Filemanager\FilemanagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** A folder with thousands of files is sent to the browser one page at a time. */
class FilemanagerPagingTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();

        Website::query()->create([
            'id' => 'site-1',
            'domain' => 'example.test',
            'status' => 'active',
            'type' => 'primary',
            'php_version' => '8.3',
            'site_owner' => 'exampleuser',
            'root_path' => '/home/exampleuser/public_html',
        ]);

        $this->withoutMiddleware(EnsurePanelSessionIsValid::class)
            ->withSession(['panel_session_token' => self::SESSION])
            ->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_the_requested_page_and_order_reach_drust_and_the_page(): void
    {
        $this->expectBrowse(['page' => 3, 'per_page' => 250, 'sort' => 'size', 'descending' => true], 3);

        $this->get($this->url(['path' => 'logs', 'list_page' => 3, 'list_size' => 250, 'list_sort' => 'size', 'list_dir' => 'desc']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('listing.total', 5000)
                ->where('listing.page', 3)
                ->where('listing.lastPage', 20)
                ->where('listing.perPage', 250)
                ->where('listing.sort', 'size')
                ->where('listing.dir', 'desc'));
    }

    public function test_unknown_values_fall_back_to_the_first_page_by_name(): void
    {
        $this->expectBrowse(['page' => 1, 'per_page' => 100, 'sort' => 'name', 'descending' => false], 1);

        $this->get($this->url(['path' => 'logs', 'list_page' => -4, 'list_size' => 999999, 'list_sort' => 'owner', 'list_dir' => ['x']]))
            ->assertOk();
    }

    public function test_an_action_returns_to_the_page_it_was_made_on(): void
    {
        $this->mock(FilemanagerService::class)->shouldReceive('createDirectory')->once();

        $response = $this->post(route('websites.filemanager.folder.store', [
            'token' => self::SESSION, 'id' => 'site-1', 'list_page' => 3, 'list_sort' => 'size',
        ]), ['path' => 'logs', 'name' => 'new']);

        $response->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(['3', 'size', 'logs'], [$query['list_page'], $query['list_sort'], $query['path']]);
        $this->assertArrayNotHasKey('list_size', $query);
    }

    public function test_a_drust_without_paging_still_lists_the_whole_folder(): void
    {
        config(['dpanel.execution_api_base_url' => 'http://drust.test']);
        Http::fake(['*' => Http::response(['success' => true, 'data' => [
            'current_path' => '', 'items' => [['name' => 'a'], ['name' => 'b']], 'directory_tree' => [],
        ]])]);

        $listing = app(FilemanagerService::class)->browseDirectory('exampleuser', '/home/exampleuser', '', false, ['per_page' => 1]);

        $this->assertSame([2, 1, 1], [$listing['total'], $listing['page'], $listing['last_page']]);
    }

    /** @param array<string, mixed> $paging */
    private function expectBrowse(array $paging, int $page): void
    {
        $mock = $this->mock(FilemanagerService::class)->shouldIgnoreMissing();
        $mock->shouldReceive('inspectWebsiteApplication')->andReturn([]);
        $mock->shouldReceive('browseDirectory')->once()
            ->withArgs(fn (...$args): bool => $args[2] === 'logs' && $args[4] === $paging)
            ->andReturn(['current_path' => 'logs', 'items' => [], 'directory_tree' => [], 'total' => 5000, 'page' => $page, 'last_page' => 20]);
    }

    /** @param array<string, mixed> $query */
    private function url(array $query): string
    {
        return route('websites.filemanager', ['token' => self::SESSION, 'id' => 'site-1', ...$query]);
    }
}
