<?php

namespace Tests\Feature;

use App\Models\Theme;
use App\Models\User;
use App\Services\Themes\ThemePackageInspector;
use App\Services\Themes\ThemeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use ZipArchive;

class ThemeSystemTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private string $themesRoot;

    private string $uploadsRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = str_repeat('a', 64);
        URL::defaults(['token' => $this->token]);
        $this->themesRoot = sys_get_temp_dir().'/dpanel-theme-feature-'.bin2hex(random_bytes(6));
        mkdir($this->themesRoot, 0755, true);
        $this->uploadsRoot = sys_get_temp_dir().'/dpanel-theme-uploads-'.bin2hex(random_bytes(6));
        config(['dpanel.themes.path' => $this->themesRoot, 'dpanel.themes.upload_path' => $this->uploadsRoot]);
    }

    protected function tearDown(): void
    {
        foreach ([$this->themesRoot, $this->uploadsRoot] as $root) {
            if (is_dir($root)) {
                chmod($root, 0755);
            }
            ThemePackageInspector::deleteDirectory($root);
        }
        parent::tearDown();
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $manifestOverrides
     * @param  array<string, string>  $extraFiles
     */
    private function makeThemeUpload(array $manifestOverrides = [], array $extraFiles = []): UploadedFile
    {
        $manifest = array_merge([
            'id' => 'aurora',
            'name' => 'Aurora',
            'version' => '1.0.0',
            'api' => 1,
            'description' => 'Clean test theme',
            'author' => 'dPanel QA',
            'color_modes' => ['dark'],
            'entry' => [
                'css' => 'dist/theme.css',
                'js' => 'dist/theme.js',
            ],
            'provides' => ['skin', 'layouts.authenticated', 'layouts.guest', 'pages.dashboard'],
        ], $manifestOverrides);

        $files = array_merge([
            'theme.json' => json_encode($manifest, JSON_THROW_ON_ERROR),
            'dist/theme.css' => ':root { --dp-slate-900: 12 18 32; }',
            'dist/theme.js' => 'window.DPanel.registerTheme({ id: "'.$manifest['id'].'", api: 1 });',
            'dist/badge.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>',
        ], $extraFiles);

        $zipPath = $this->themesRoot.'/upload-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($zipPath, $manifest['id'].'.zip', 'application/zip', null, true);
    }

    private function actingInPanel(User $user)
    {
        return $this->withoutMiddleware([
            \App\Http\Middleware\EnsurePanelSessionIsValid::class,
            \App\Http\Middleware\CheckFeaturePermission::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ])->actingAs($user)->withSession(['panel_session_token' => $this->token]);
    }

    public function test_admin_can_upload_update_set_default_toggle_and_delete_themes(): void
    {
        $admin = $this->makeUser('admin');
        $userA = $this->makeUser('general');
        $userB = $this->makeUser('general');

        // 1. Install new theme (201)
        $installRes = $this->actingInPanel($admin)->postJson(
            "/dpt{$this->token}/settings/appearance/themes",
            ['archive' => $this->makeThemeUpload()],
        );
        $installRes->assertCreated()->assertJsonPath('updated', false)->assertJsonPath('theme.slug', 'aurora');

        $theme = Theme::query()->where('slug', 'aurora')->firstOrFail();
        $firstRelease = $theme->releaseTag();
        $this->assertMatchesRegularExpression('/^1\.0\.0-[0-9a-f]{8}$/', $firstRelease);

        // 2. Re-uploading same version with changed CSS produces a new {version}-{checksum8} release tag (200)
        $updateRes = $this->actingInPanel($admin)->postJson(
            "/dpt{$this->token}/settings/appearance/themes",
            ['archive' => $this->makeThemeUpload([], ['dist/theme.css' => ':root { --dp-slate-900: 1 2 3; }'])],
        );
        $updateRes->assertOk()->assertJsonPath('updated', true);

        $theme->refresh();
        $secondRelease = $theme->releaseTag();
        $this->assertNotSame($firstRelease, $secondRelease);

        // 3. Per-user selection isolation
        $this->actingInPanel($userA)
            ->patchJson("/dpt{$this->token}/settings/appearance/theme", ['theme' => 'aurora'])
            ->assertOk()
            ->assertJsonPath('theme.slug', 'aurora');

        $resolver = app(ThemeResolver::class);
        $this->assertSame('aurora', $resolver->forUser($userA->fresh())['slug']);
        $this->assertSame('default', $resolver->forUser($userB->fresh())['slug']);
        $this->assertSame('default', $resolver->forUser($userA->fresh(), true)['slug'], '?theme=default safe mode');

        // 4. Server default applies to guests & users with ui_theme = NULL, and Blade injects <link>
        $this->actingInPanel($admin)
            ->postJson("/dpt{$this->token}/settings/appearance/themes/{$theme->id}/default")
            ->assertOk();

        $this->assertSame('aurora', $resolver->forUser($userB->fresh())['slug']);
        $this->assertSame('aurora', $resolver->forUser(null)['slug']);

        $loginHtml = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('data-dp-theme="aurora"', $loginHtml);
        $this->assertStringContainsString('data-dp-forced-mode="dark"', $loginHtml);
        $this->assertStringContainsString("href=\"/themes/aurora/{$secondRelease}/dist/theme.css\"", $loginHtml);

        // 5. Public asset serving headers & security
        $this->get("/themes/aurora/{$secondRelease}/dist/theme.css")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

        $this->get("/themes/aurora/{$firstRelease}/dist/theme.css")
            ->assertOk()
            ->assertHeader('Cache-Control', 'must-revalidate, no-cache, public');

        $this->get("/themes/aurora/{$secondRelease}/dist/badge.svg")
            ->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");

        $this->get("/themes/aurora/{$secondRelease}/theme.json")->assertNotFound();

        // 5b. Settings -> Appearance page renders for both admin and general users with proper canManage flag
        $this->actingInPanel($admin)
            ->get("/dpt{$this->token}/settings/appearance")
            ->assertOk()
            ->assertSee('Settings\/Appearance\/Index', false)
            ->assertSee('&quot;canManage&quot;:true', false);

        $this->actingInPanel($userA)
            ->get("/dpt{$this->token}/settings/appearance")
            ->assertOk()
            ->assertSee('Settings\/Appearance\/Index', false)
            ->assertSee('&quot;canManage&quot;:false', false);

        // 6. Client error reporting saves diagnostics on the theme
        $this->actingInPanel($userA)
            ->postJson("/dpt{$this->token}/settings/appearance/themes/aurora/report", ['error' => 'Render crashed in layout'])
            ->assertOk();
        $this->assertSame('Render crashed in layout', $theme->fresh()->last_error);

        // 7. Disabling current server default falls server default back to built-in default
        $this->actingInPanel($admin)
            ->putJson("/dpt{$this->token}/settings/appearance/themes/{$theme->id}/state", ['enabled' => false])
            ->assertOk();

        $this->assertSame('default', $resolver->forUser($userA->fresh())['slug']);
        $this->assertTrue($resolver->forUser($userA->fresh())['fallback']);
        $this->get("/themes/aurora/{$secondRelease}/dist/theme.css")->assertNotFound();

        // 8. Deleting theme resets users.ui_theme = NULL and cleans files on disk
        $this->actingInPanel($admin)
            ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$theme->id}")
            ->assertOk();

        $this->assertNull($userA->fresh()->ui_theme);
        $this->assertDirectoryDoesNotExist($this->uploadsRoot.'/aurora');
        $this->assertSame('default', $resolver->forUser($userA->fresh())['slug']);
    }

    public function test_non_admin_cannot_manage_themes_and_default_theme_is_protected(): void
    {
        $admin = $this->makeUser('admin');
        $general = $this->makeUser('general');
        $reseller = $this->makeUser('reseller');

        $default = Theme::query()->where('slug', Theme::BUILTIN_DEFAULT)->firstOrFail();

        // Non-admins get 403 on upload/default/state/delete
        foreach ([$general, $reseller] as $nonAdmin) {
            $this->actingInPanel($nonAdmin)
                ->postJson("/dpt{$this->token}/settings/appearance/themes", ['archive' => $this->makeThemeUpload()])
                ->assertForbidden();

            $this->actingInPanel($nonAdmin)
                ->postJson("/dpt{$this->token}/settings/appearance/themes/{$default->id}/default")
                ->assertForbidden();

            $this->actingInPanel($nonAdmin)
                ->putJson("/dpt{$this->token}/settings/appearance/themes/{$default->id}/state", ['enabled' => false])
                ->assertForbidden();

            $this->actingInPanel($nonAdmin)
                ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$default->id}")
                ->assertForbidden();
        }

        // Even admin cannot delete or disable built-in default theme
        $this->actingInPanel($admin)
            ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$default->id}")
            ->assertUnprocessable();

        $this->actingInPanel($admin)
            ->putJson("/dpt{$this->token}/settings/appearance/themes/{$default->id}/state", ['enabled' => false])
            ->assertUnprocessable();
    }

    public function test_missing_entry_file_on_disk_falls_back_to_default(): void
    {
        $admin = $this->makeUser('admin');
        $user = $this->makeUser('general');

        $this->actingInPanel($admin)
            ->postJson("/dpt{$this->token}/settings/appearance/themes", ['archive' => $this->makeThemeUpload()])
            ->assertCreated();

        $this->actingInPanel($user)
            ->patchJson("/dpt{$this->token}/settings/appearance/theme", ['theme' => 'aurora'])
            ->assertOk();

        // Simulate missing file on disk
        @unlink($this->uploadsRoot.'/aurora/dist/theme.js');

        $resolved = app(ThemeResolver::class)->forUser($user->fresh());
        $this->assertSame('default', $resolved['slug']);
        $this->assertTrue($resolved['fallback']);
    }

    public function test_whmcs_style_folder_auto_discovery_and_role_page_hooks(): void
    {
        $admin = $this->makeUser('admin');
        $reseller = $this->makeUser('reseller');

        // Drop a built theme folder directly into themes/custom-whmcs/ (with dev source files alongside dist/)
        $folder = $this->themesRoot.'/custom-whmcs';
        mkdir($folder.'/dist', 0755, true);
        mkdir($folder.'/src', 0755, true);
        mkdir($folder.'/node_modules/pkg', 0755, true);
        file_put_contents($folder.'/theme.json', json_encode([
            'id' => 'custom-whmcs',
            'name' => 'Custom WHMCS Style',
            'version' => '2.0.0',
            'api' => 1,
            'screenshot' => 'screenshot.jpg',
            'entry' => ['css' => 'dist/theme.css', 'js' => 'dist/theme.js'],
            'provides' => ['skin', 'layouts.admin', 'layouts.reseller', 'layouts.user', 'layouts.guest', 'layouts.legal', 'pages.*'],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($folder.'/dist/theme.css', ':root { --dp-surface: 250 250 255; }');
        file_put_contents($folder.'/dist/theme.js', 'window.DPanel.registerTheme({ id: "custom-whmcs", api: 1 });');
        file_put_contents($folder.'/screenshot.jpg', "\xFF\xD8\xFF\xE0fakejpg");
        // Dev files that MUST NEVER be exposed publicly via ThemeAssetController
        mkdir($folder.'/layouts', 0755, true);
        mkdir($folder.'/pages/Auth', 0755, true);
        file_put_contents($folder.'/theme.css', '/* source css */');
        file_put_contents($folder.'/layouts/AdminLayout.vue', '<template><slot/></template>');
        file_put_contents($folder.'/pages/Auth/Login.vue', '<template><div/></template>');
        file_put_contents($folder.'/src/index.js', 'secret source');
        file_put_contents($folder.'/package.json', '{"name":"custom-whmcs"}');
        file_put_contents($folder.'/vite.config.js', 'export default {};');
        file_put_contents($folder.'/node_modules/pkg/index.js', 'module.exports = {};');

        // Drop a _kit helper folder and an invalid folder to verify syncFromDisk() skips both cleanly
        mkdir($this->themesRoot.'/_kit/starter', 0755, true);
        file_put_contents($this->themesRoot.'/_kit/starter/theme.json', '{"id":"starter"}');
        mkdir($this->themesRoot.'/broken-folder', 0755, true);
        file_put_contents($this->themesRoot.'/broken-folder/theme.json', '{invalid json');

        // Opening Settings -> Appearance triggers syncFromDisk() automatically
        $html = $this->actingInPanel($admin)
            ->get("/dpt{$this->token}/settings/appearance")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-dp-role="admin"', $html);
        $this->assertStringContainsString('data-dp-page="Settings/Appearance/Index"', $html);
        $this->assertStringContainsString('custom-whmcs', $html);

        $theme = Theme::query()->where('slug', 'custom-whmcs')->firstOrFail();
        $this->assertSame('2.0.0', $theme->version);
        $this->assertNull(Theme::query()->where('slug', 'broken-folder')->first());
        $this->assertNull(Theme::query()->where('slug', '_kit')->first());

        // Security boundary: ThemeAssetController ONLY serves dist/* and declared screenshot
        $release = $theme->releaseTag();
        $this->get("/themes/custom-whmcs/{$release}/dist/theme.css")->assertOk();
        $this->get("/themes/custom-whmcs/{$release}/dist/theme.js")->assertOk();
        $this->get("/themes/custom-whmcs/{$release}/screenshot.jpg")->assertOk();
        $this->get("/themes/custom-whmcs/{$release}/theme.css")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/layouts/AdminLayout.vue")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/pages/Auth/Login.vue")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/src/index.js")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/package.json")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/vite.config.js")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/node_modules/pkg/index.js")->assertNotFound();
        $this->get("/themes/custom-whmcs/{$release}/theme.json")->assertNotFound();

        // Reseller sees data-dp-role="reseller" and can select the auto-discovered theme
        $resellerHtml = $this->actingInPanel($reseller)
            ->get("/dpt{$this->token}/settings/appearance")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-dp-role="reseller"', $resellerHtml);

        $this->actingInPanel($reseller)
            ->patchJson("/dpt{$this->token}/settings/appearance/theme", ['theme' => 'custom-whmcs'])
            ->assertOk()
            ->assertJsonPath('theme.slug', 'custom-whmcs');
    }

    public function test_admin_can_view_in_panel_theme_guide_and_non_admins_are_blocked(): void
    {
        $admin = $this->makeUser('admin');
        $general = $this->makeUser('general');
        $reseller = $this->makeUser('reseller');

        $this->actingInPanel($admin)
            ->get("/dpt{$this->token}/settings/appearance/guide")
            ->assertOk()
            ->assertSee('Settings\/Appearance\/Guide', false)
            ->assertSee('Dashboard\/Dashboard', false);

        foreach ([$general, $reseller] as $nonAdmin) {
            $this->actingInPanel($nonAdmin)
                ->get("/dpt{$this->token}/settings/appearance/guide")
                ->assertForbidden();
        }
    }

    private function bundleTheme(string $slug): void
    {
        mkdir($this->themesRoot."/{$slug}/dist", 0755, true);
        file_put_contents($this->themesRoot."/{$slug}/theme.json", json_encode([
            'id' => $slug, 'name' => 'Bundled', 'version' => '1.0.0', 'api' => 1,
            'entry' => ['css' => 'dist/theme.css'],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->themesRoot."/{$slug}/dist/theme.css", ':root { --dp-surface: 1 1 1; }');
    }

    private function requireEnforcedPermissions(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            $this->markTestSkipped('Folder permissions are not enforced for this user.');
        }
    }

    /** The installer leaves dpanel/themes root-owned, so the panel cannot write there. */
    public function test_upload_and_delete_work_when_the_bundled_themes_folder_is_read_only(): void
    {
        $this->requireEnforcedPermissions();
        $admin = $this->makeUser('admin');
        $upload = $this->makeThemeUpload();
        $this->bundleTheme('bundled');
        chmod($this->themesRoot, 0555);

        $this->actingInPanel($admin)
            ->postJson("/dpt{$this->token}/settings/appearance/themes", ['archive' => $upload])
            ->assertCreated();
        $this->assertFileExists($this->uploadsRoot.'/aurora/dist/theme.css');

        $aurora = Theme::query()->where('slug', 'aurora')->firstOrFail();
        $this->get("/themes/aurora/{$aurora->releaseTag()}/dist/theme.css")->assertOk();
        $this->actingInPanel($admin)
            ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$aurora->id}")
            ->assertOk();

        // The folder scan on this page must not bring the deleted theme back.
        $this->actingInPanel($admin)->get("/dpt{$this->token}/settings/appearance")->assertOk();
        $this->assertDatabaseMissing('themes', ['slug' => 'aurora']);

        // A bundled theme cannot be removed: say so and leave it and its users alone.
        $admin->forceFill(['ui_theme' => 'bundled'])->save();
        $bundled = Theme::query()->where('slug', 'bundled')->firstOrFail();
        $this->actingInPanel($admin)
            ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$bundled->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->assertDatabaseHas('themes', ['slug' => 'bundled']);
        $this->assertSame('bundled', $admin->fresh()->ui_theme);
        $this->assertFileExists($this->themesRoot.'/bundled/dist/theme.css');
    }

    public function test_an_unwritable_uploads_folder_is_reported(): void
    {
        $this->requireEnforcedPermissions();
        $admin = $this->makeUser('admin');
        mkdir($this->uploadsRoot, 0555, true);

        $this->actingInPanel($admin)
            ->postJson("/dpt{$this->token}/settings/appearance/themes", ['archive' => $this->makeThemeUpload()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->assertDatabaseMissing('themes', ['slug' => 'aurora']);
    }

    public function test_an_upload_replaces_a_bundled_theme_until_it_is_deleted(): void
    {
        $admin = $this->makeUser('admin');
        $this->bundleTheme('aurora');
        $open = fn () => $this->actingInPanel($admin)->get("/dpt{$this->token}/settings/appearance")->assertOk();

        $open();
        $this->actingInPanel($admin)
            ->postJson("/dpt{$this->token}/settings/appearance/themes", ['archive' => $this->makeThemeUpload(['version' => '2.0.0'])])
            ->assertOk()
            ->assertJsonPath('updated', true);
        $open();
        $theme = Theme::query()->where('slug', 'aurora')->firstOrFail();
        $this->assertSame('2.0.0', $theme->version);

        $this->actingInPanel($admin)
            ->deleteJson("/dpt{$this->token}/settings/appearance/themes/{$theme->id}")
            ->assertOk();
        $open();
        $this->assertSame('1.0.0', Theme::query()->where('slug', 'aurora')->firstOrFail()->version);
    }
}
