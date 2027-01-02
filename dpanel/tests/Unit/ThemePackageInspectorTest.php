<?php

namespace Tests\Unit;

use App\Services\Themes\ThemePackageInspector;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class ThemePackageInspectorTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir().'/dpanel-theme-unit-'.bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        ThemePackageInspector::deleteDirectory($this->tmpDir);
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function manifestJson(array $overrides = []): string
    {
        return json_encode(array_merge([
            'id' => 'aurora-glass',
            'name' => 'Aurora Glass',
            'version' => '1.0.0',
            'api' => 1,
            'description' => 'Unit test theme',
            'author' => 'dPanel QA',
            'color_modes' => ['light', 'dark'],
            'entry' => [
                'css' => 'dist/theme.css',
                'js' => 'dist/theme.js',
            ],
            'provides' => ['skin', 'layouts.authenticated', 'pages.dashboard'],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    /** @param array<string, string> $files */
    private function makeZip(string $name, array $files, ?callable $customize = null): string
    {
        $path = $this->tmpDir.'/'.$name;
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $entryName => $content) {
            $zip->addFromString($entryName, $content);
        }
        if ($customize !== null) {
            $customize($zip);
        }
        $zip->close();

        return $path;
    }

    private function inspect(string $zipPath): array
    {
        $staging = $this->tmpDir.'/staging-'.bin2hex(random_bytes(4));

        return (new ThemePackageInspector)->inspectAndStage($zipPath, $staging, '1.0.0');
    }

    public function test_valid_wrapped_theme_with_macos_metadata_is_accepted(): void
    {
        $zipPath = $this->makeZip('valid.zip', [
            'aurora-1.0.0/theme.json' => $this->manifestJson(['color_modes' => ['dark']]),
            'aurora-1.0.0/dist/theme.css' => ':root { --dp-slate-900: 10 14 25; }',
            'aurora-1.0.0/dist/theme.js' => 'window.DPanel.registerTheme({ id: "aurora-glass", api: 1 });',
            'aurora-1.0.0/dist/icon.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"/></svg>',
            '__MACOSX/._theme.json' => 'junk',
            'aurora-1.0.0/.DS_Store' => 'junk',
        ]);

        $staging = $this->tmpDir.'/staging-valid';
        $result = (new ThemePackageInspector)->inspectAndStage($zipPath, $staging, '1.0.0');

        $this->assertSame('aurora-glass', $result['manifest']->id);
        $this->assertSame(['dark'], $result['manifest']->colorModes);
        $this->assertContains('pages.dashboard', $result['manifest']->provides);
        $this->assertSame(64, strlen($result['checksum']));
        $this->assertFileExists($staging.'/dist/theme.css');
        $this->assertFileDoesNotExist($staging.'/.DS_Store');
    }

    public function test_blocks_path_traversal_entries(): void
    {
        foreach (['../escape.css', 'dist/../../escape.css', 'dist\\escape.css', '/etc/passwd.css'] as $badPath) {
            $zipPath = $this->makeZip('trav-'.md5($badPath).'.zip', [
                'theme.json' => $this->manifestJson(),
                'dist/theme.css' => 'body{}',
                'dist/theme.js' => '/* ok */',
                $badPath => 'evil',
            ]);

            try {
                $this->inspect($zipPath);
                $this->fail("Expected traversal path {$badPath} to be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('theme', $e->errors());
            }
        }
    }

    public function test_blocks_php_shell_double_extension_and_dotfiles(): void
    {
        $badFiles = [
            'shell.php' => 'echo 1;',
            'dist/shell.phtml' => 'echo 1;',
            'dist/shell.php.png' => 'PNG',
            'dist/run.sh' => 'echo hi',
            '.htaccess' => 'Options +Indexes',
            'dist/.user.ini' => 'auto_prepend_file=x',
        ];

        foreach ($badFiles as $name => $content) {
            $zipPath = $this->makeZip('bad-'.md5($name).'.zip', [
                'theme.json' => $this->manifestJson(),
                'dist/theme.css' => 'body{}',
                'dist/theme.js' => '/* ok */',
                $name => $content,
            ]);

            try {
                $this->inspect($zipPath);
                $this->fail("Expected forbidden file {$name} to be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('theme', $e->errors());
            }
        }
    }

    public function test_blocks_php_tags_shebang_and_svg_scripts(): void
    {
        $cases = [
            ['dist/theme.css' => '/* <?php system($_GET["c"]); ?> */'],
            ['dist/theme.js' => '<?= "owned" ?>'],
            ['dist/theme.js' => "#!/bin/bash\nrm -rf /"],
            ['dist/logo.svg' => '<svg><script>alert(1)</script></svg>'],
            ['dist/logo.svg' => '<svg onload="alert(1)"></svg>'],
            ['dist/logo.svg' => '<svg><a href="javascript:alert(1)">x</a></svg>'],
        ];

        foreach ($cases as $idx => $override) {
            $files = array_merge([
                'theme.json' => $this->manifestJson(),
                'dist/theme.css' => 'body{}',
                'dist/theme.js' => '/* ok */',
            ], $override);

            $zipPath = $this->makeZip("content-{$idx}.zip", $files);

            try {
                $this->inspect($zipPath);
                $this->fail("Expected dangerous content case #{$idx} to be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('theme', $e->errors());
            }
        }
    }

    public function test_blocks_unix_symlinks(): void
    {
        $zipPath = $this->makeZip('symlink.zip', [
            'theme.json' => $this->manifestJson(),
            'dist/theme.css' => 'body{}',
            'dist/theme.js' => '/* ok */',
            'dist/link.css' => '/etc/passwd',
        ], function (ZipArchive $zip): void {
            // S_IFLNK (0120000) | 0777 in upper 16 bits of Unix external attributes.
            $zip->setExternalAttributesName('dist/link.css', ZipArchive::OPSYS_UNIX, (0120777 << 16));
        });

        $this->expectException(ValidationException::class);
        $this->inspect($zipPath);
    }

    public function test_blocks_zip_bomb_compression_ratio(): void
    {
        config(['dpanel.themes.max_compression_ratio' => 20]);

        $zipPath = $this->makeZip('bomb.zip', [
            'theme.json' => $this->manifestJson(),
            'dist/theme.css' => str_repeat(' ', 2 * 1024 * 1024),
            'dist/theme.js' => '/* ok */',
        ]);

        $this->expectException(ValidationException::class);
        $this->inspect($zipPath);
    }

    public function test_blocks_reserved_default_id_and_bad_api_and_missing_entry(): void
    {
        foreach ([
            $this->manifestJson(['id' => 'default']),
            $this->manifestJson(['api' => 99]),
            $this->manifestJson(['entry' => ['css' => 'dist/missing.css']]),
        ] as $idx => $badManifest) {
            $zipPath = $this->makeZip("manifest-{$idx}.zip", [
                'theme.json' => $badManifest,
                'dist/theme.css' => 'body{}',
                'dist/theme.js' => '/* ok */',
            ]);

            try {
                $this->inspect($zipPath);
                $this->fail("Expected manifest case #{$idx} to be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('theme', $e->errors());
            }
        }
    }

    /** @return array<string, array{mixed, string|null}> */
    public static function designs(): array
    {
        return [
            'a colour' => [['primary' => '#0D9488'], null],
            'empty' => [new \stdClass, null],
            'a colour name' => [['primary' => 'teal'], 'design.primary'],
            'css in the colour' => [['primary' => "#0d9488;}\n"], 'design.primary'],
            'an unknown key' => [['primray' => '#0d9488'], 'design.primray'],
            'a list' => [['#0d9488'], 'design: must be an object'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('designs')]
    public function test_design_accepts_only_a_primary_colour(mixed $design, ?string $error): void
    {
        $json = $this->manifestJson(['design' => $design, 'provides' => ['skin', 'parts.sidebar', 'parts.topbar', 'parts.footer']]);
        try {
            $manifest = \App\Services\Themes\ThemeManifest::parse($json);
            $this->assertNull($error, 'The design should have been rejected.');
            $this->assertContains('parts.sidebar', $manifest->provides);
        } catch (ValidationException $e) {
            $this->assertNotNull($error, $e->getMessage());
            $this->assertStringContainsString($error, implode(' ', $e->errors()['theme']));
        }
    }
}
