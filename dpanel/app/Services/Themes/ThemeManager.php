<?php

namespace App\Services\Themes;

use App\Models\Theme;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Installs, updates, enables/disables, selects, and deletes uploadable UI themes.
 */
class ThemeManager
{
    public function __construct(
        private readonly ThemePackageInspector $inspector,
        private readonly ActivityLogService $activityLog,
    ) {}

    /** Themes shipped with the panel or built with the theme CLI. Read-only on an installed server. */
    public function themesRoot(): string
    {
        return rtrim((string) config('dpanel.themes.path', base_path('themes')), DIRECTORY_SEPARATOR);
    }

    /** Themes uploaded in the panel. Under storage/, the only tree the web user may write to. */
    public function uploadsRoot(): string
    {
        return rtrim((string) config('dpanel.themes.upload_path', storage_path('app/themes')), DIRECTORY_SEPARATOR);
    }

    /** Where a theme's files are. An uploaded theme wins over a bundled one with the same id. */
    public function themeDirectory(string $slug): string
    {
        $uploaded = $this->uploadsRoot().DIRECTORY_SEPARATOR.$slug;

        return is_dir($uploaded) ? $uploaded : $this->themesRoot().DIRECTORY_SEPARATOR.$slug;
    }

    /**
     * Guarantee that the built-in `default` theme record always exists.
     */
    public function ensureBuiltinDefault(): Theme
    {
        $existing = Theme::query()->where('slug', Theme::BUILTIN_DEFAULT)->first();
        if ($existing) {
            return $existing;
        }

        $hasAnyDefault = Theme::query()->where('is_default', true)->exists();

        return Theme::query()->create([
            'slug' => Theme::BUILTIN_DEFAULT,
            'name' => 'dPanel Default',
            'version' => '1.0.0',
            'description' => 'The built-in dPanel theme.',
            'author' => 'dPanel',
            'homepage' => null,
            'api_version' => Theme::SUPPORTED_API_VERSION,
            'manifest' => [
                'id' => Theme::BUILTIN_DEFAULT,
                'name' => 'dPanel Default',
                'version' => '1.0.0',
                'api' => Theme::SUPPORTED_API_VERSION,
                'description' => 'The built-in dPanel theme.',
                'author' => 'dPanel',
                'color_modes' => ['light', 'dark'],
                'entry' => [],
                'provides' => ['skin', 'layouts.authenticated', 'layouts.guest'],
            ],
            'checksum' => null,
            'is_builtin' => true,
            'is_default' => ! $hasAnyDefault,
            'enabled' => true,
        ]);
    }

    /**
     * WHMCS-style folder auto-discovery: scans `dpanel/themes/<slug>/` and the
     * uploaded themes for valid theme folders containing `theme.json` and built `dist/` files, registers
     * newly dropped folders in the `themes` table, and refreshes metadata/checksum
     * whenever a folder was rebuilt on disk.
     */
    public function syncFromDisk(): int
    {
        return $this->syncRoot($this->themesRoot()) + $this->syncRoot($this->uploadsRoot());
    }

    private function syncRoot(string $root): int
    {
        if (! is_dir($root)) {
            return 0;
        }

        $realRoot = realpath($root);
        if ($realRoot === false) {
            return 0;
        }

        $synced = 0;
        $entries = @scandir($realRoot) ?: [];

        foreach ($entries as $dirName) {
            if ($dirName === '.' || $dirName === '..' || str_starts_with($dirName, '.') || str_starts_with($dirName, '_') || $dirName === Theme::BUILTIN_DEFAULT) {
                continue;
            }
            if (! preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $dirName)) {
                continue;
            }

            $dirPath = $realRoot.DIRECTORY_SEPARATOR.$dirName;
            if (is_link($dirPath) || ! is_dir($dirPath)) {
                continue;
            }
            // A bundled theme replaced by an upload: the uploaded copy is the one in use.
            if (realpath($this->themeDirectory($dirName)) !== realpath($dirPath)) {
                continue;
            }

            $realDir = realpath($dirPath);
            if ($realDir === false || ! str_starts_with($realDir, rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                continue;
            }

            $manifestPath = $realDir.DIRECTORY_SEPARATOR.'theme.json';
            if (is_link($manifestPath) || ! is_file($manifestPath) || filesize($manifestPath) > ThemeManifest::MAX_BYTES) {
                continue;
            }

            try {
                $manifestJson = (string) file_get_contents($manifestPath);
                $manifest = ThemeManifest::parse($manifestJson, (string) config('app.version', ''));
            } catch (\Throwable) {
                continue;
            }

            if ($manifest->id !== $dirName) {
                continue;
            }

            $diskChecksum = $this->computeDirectoryChecksum($realDir, $manifest);
            if ($diskChecksum === null) {
                continue;
            }

            $existing = Theme::query()->where('slug', $manifest->id)->first();
            if ($existing) {
                if ($existing->isBuiltinDefault()) {
                    continue;
                }
                $needsRefresh = $existing->version !== $manifest->version
                    || $existing->name !== $manifest->name
                    || $existing->manifest != $manifest->raw
                    || $existing->checksum !== $diskChecksum;

                if ($needsRefresh) {
                    $existing->forceFill([
                        'name' => $manifest->name,
                        'version' => $manifest->version,
                        'description' => $manifest->description,
                        'author' => $manifest->author,
                        'homepage' => $manifest->homepage,
                        'api_version' => $manifest->api,
                        'manifest' => $manifest->raw,
                        'checksum' => $diskChecksum,
                        'last_error' => null,
                        'last_error_at' => null,
                    ])->save();
                    $synced++;
                }

                continue;
            }

            Theme::query()->create([
                'slug' => $manifest->id,
                'name' => $manifest->name,
                'version' => $manifest->version,
                'description' => $manifest->description,
                'author' => $manifest->author,
                'homepage' => $manifest->homepage,
                'api_version' => $manifest->api,
                'manifest' => $manifest->raw,
                'checksum' => $diskChecksum,
                'is_builtin' => false,
                'is_default' => false,
                'enabled' => true,
            ]);
            $synced++;
        }

        return $synced;
    }

    /**
     * Compute a deterministic SHA-256 over theme.json and all declared entry/screenshot
     * files inside a validated theme directory, ensuring ZIP installs, `npm run theme:build`,
     * and `git pull` all produce identical content-addressed release tags.
     */
    private function computeDirectoryChecksum(string $realDir, ThemeManifest $manifest): ?string
    {
        $prefix = rtrim($realDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $manifestPath = $realDir.DIRECTORY_SEPARATOR.'theme.json';
        if (is_link($manifestPath) || ! is_file($manifestPath)) {
            return null;
        }

        $watchedPaths = ['theme.json' => $manifestPath];
        foreach (array_filter([$manifest->entryCss, $manifest->entryJs, $manifest->screenshot]) as $rel) {
            $candidate = $realDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $resolved = is_link($candidate) ? false : realpath($candidate);
            if ($resolved === false || ! is_file($resolved) || ! str_starts_with($resolved, $prefix)) {
                return null;
            }
            $watchedPaths[$rel] = $resolved;
        }

        $hashCtx = hash_init('sha256');
        foreach ($watchedPaths as $relKey => $filePath) {
            hash_update($hashCtx, $relKey."\0");
            hash_update_file($hashCtx, $filePath);
        }

        return hash_final($hashCtx);
    }

    /**
     * Install a new theme or update an existing theme with the same `id` from a `.zip`.
     *
     * @return array{theme: Theme, updated: bool}
     */
    public function installFromZip(User $admin, string $zipPath): array
    {
        $this->ensureBuiltinDefault();

        $root = $this->uploadsRoot();
        $stagingParent = $root.DIRECTORY_SEPARATOR.'.staging';
        if ((! is_dir($stagingParent) && ! @mkdir($stagingParent, 0755, true) && ! is_dir($stagingParent))
            || ! is_writable($root) || ! is_writable($stagingParent)) {
            throw ValidationException::withMessages(['theme' => ["The panel cannot write to {$root}. Check the folder's owner and permissions."]]);
        }

        $stagingDir = $stagingParent.DIRECTORY_SEPARATOR.(string) Str::uuid();
        $inspected = $this->inspector->inspectAndStage($zipPath, $stagingDir);
        $manifest = $inspected['manifest'];

        $targetDir = $root.DIRECTORY_SEPARATOR.$manifest->id;
        $backupDir = null;
        $existing = Theme::query()->where('slug', $manifest->id)->first();
        $previousVersion = $existing?->version;

        if ($existing && $existing->isBuiltinDefault()) {
            ThemePackageInspector::deleteDirectory($stagingDir);
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be overwritten.']]);
        }

        try {
            if (is_dir($targetDir)) {
                $backupDir = $stagingParent.DIRECTORY_SEPARATOR.'.backup-'.$manifest->id.'-'.(string) Str::uuid();
                if (! @rename($targetDir, $backupDir)) {
                    throw new \RuntimeException('Failed to back up previous theme files before update.');
                }
            }

            if (! @rename($stagingDir, $targetDir)) {
                throw new \RuntimeException('Failed to move validated theme into place.');
            }

            $realTarget = realpath($targetDir);
            $contentChecksum = ($realTarget !== false ? $this->computeDirectoryChecksum($realTarget, $manifest) : null)
                ?? $inspected['checksum'];

            $theme = DB::transaction(function () use ($admin, $existing, $manifest, $contentChecksum): Theme {
                $attributes = [
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'description' => $manifest->description,
                    'author' => $manifest->author,
                    'homepage' => $manifest->homepage,
                    'api_version' => $manifest->api,
                    'manifest' => $manifest->raw,
                    'checksum' => $contentChecksum,
                    'installed_by' => $admin->id,
                    'last_error' => null,
                    'last_error_at' => null,
                ];

                if ($existing) {
                    $existing->forceFill($attributes)->save();

                    return $existing->refresh();
                }

                return Theme::query()->create($attributes + [
                    'slug' => $manifest->id,
                    'is_builtin' => false,
                    'is_default' => false,
                    'enabled' => true,
                ]);
            });

            if ($backupDir !== null) {
                ThemePackageInspector::deleteDirectory($backupDir);
            }
        } catch (\Throwable $e) {
            ThemePackageInspector::deleteDirectory($stagingDir);
            if ($backupDir !== null && is_dir($backupDir)) {
                ThemePackageInspector::deleteDirectory($targetDir);
                @rename($backupDir, $targetDir);
            }
            throw $e;
        }

        $updated = $existing !== null;
        $this->activityLog->log($updated ? 'theme.updated' : 'theme.installed', $theme, [
            'slug' => $theme->slug,
            'version' => $theme->version,
            'previous_version' => $previousVersion,
            'checksum' => $theme->checksum,
        ]);

        return ['theme' => $theme, 'updated' => $updated];
    }

    /**
     * Persist a user's personal theme selection. Passing null or '' resets them
     * to follow the server-wide default theme.
     */
    public function selectForUser(User $user, ?string $slug, ThemeResolver $resolver): void
    {
        $slug = $slug !== null ? trim($slug) : null;
        if ($slug === null || $slug === '') {
            $user->forceFill(['ui_theme' => null])->save();

            return;
        }

        $theme = Theme::query()->where('slug', $slug)->first();
        if (! $theme || ! $resolver->isUsable($theme)) {
            throw ValidationException::withMessages(['theme' => ['The selected theme is unavailable or disabled.']]);
        }

        $user->forceFill(['ui_theme' => $theme->slug])->save();
    }

    /**
     * Set the server-wide default theme used by guests and users with ui_theme = NULL.
     */
    public function setServerDefault(User $admin, Theme $theme, ThemeResolver $resolver): Theme
    {
        if (! $resolver->isUsable($theme)) {
            throw ValidationException::withMessages(['theme' => ['Only an enabled, compatible theme can be set as the server default.']]);
        }

        DB::transaction(function () use ($theme): void {
            Theme::query()->where('is_default', true)->update(['is_default' => false]);
            $theme->forceFill(['is_default' => true])->save();
        });

        $this->activityLog->log('theme.default_changed', $theme, [
            'slug' => $theme->slug,
            'version' => $theme->version,
            'changed_by' => $admin->id,
        ]);

        return $theme->refresh();
    }

    public function setEnabled(User $admin, Theme $theme, bool $enabled): Theme
    {
        if ($theme->isBuiltinDefault() && ! $enabled) {
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be disabled.']]);
        }

        DB::transaction(function () use ($theme, $enabled): void {
            $theme->forceFill(['enabled' => $enabled])->save();

            if (! $enabled && $theme->is_default) {
                $theme->forceFill(['is_default' => false])->save();
                $default = $this->ensureBuiltinDefault();
                $default->forceFill(['is_default' => true])->save();
            }
        });

        $this->activityLog->log($enabled ? 'theme.enabled' : 'theme.disabled', $theme, [
            'slug' => $theme->slug,
            'changed_by' => $admin->id,
        ]);

        return $theme->refresh();
    }

    /**
     * Delete a theme, reset all users using it back to server default, and remove
     * its files. Refuses to delete the built-in `default` theme, and any theme whose
     * files cannot be removed: the next folder scan would bring it back.
     */
    public function delete(User $admin, Theme $theme): void
    {
        if ($theme->isBuiltinDefault()) {
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be deleted.']]);
        }

        $slug = $theme->slug;
        $wasDefault = $theme->is_default;

        // Moved aside first, so a failure on either side leaves the theme whole.
        $dir = $this->themeDirectory($slug);
        $trash = null;
        if (is_dir($dir)) {
            $trash = dirname($dir).DIRECTORY_SEPARATOR.'.trash-'.$slug.'-'.(string) Str::uuid();
            if (! @rename($dir, $trash)) {
                throw ValidationException::withMessages(['theme' => [
                    dirname($dir) === $this->themesRoot()
                        ? "{$theme->name} is installed in the panel's own themes folder, which the panel cannot change. Disable it instead."
                        : "The files of {$theme->name} could not be removed. Check the owner and permissions of ".dirname($dir).'.',
                ]]);
            }
        }

        try {
            DB::transaction(function () use ($theme, $slug, $wasDefault): void {
                User::query()->withoutGlobalScopes()->where('ui_theme', $slug)->update(['ui_theme' => null]);
                $theme->delete();

                if ($wasDefault) {
                    $default = $this->ensureBuiltinDefault();
                    Theme::query()->where('is_default', true)->update(['is_default' => false]);
                    $default->forceFill(['is_default' => true])->save();
                }
            });
        } catch (\Throwable $e) {
            if ($trash !== null) {
                @rename($trash, $dir);
            }
            throw $e;
        }

        if ($trash !== null) {
            ThemePackageInspector::deleteDirectory($trash);
        }

        $this->activityLog->log('theme.deleted', null, [
            'slug' => $slug,
            'deleted_by' => $admin->id,
        ]);
    }

    public function recordClientError(Theme $theme, string $message): void
    {
        if ($theme->isBuiltinDefault()) {
            return;
        }

        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($message)) ?? '');
        if ($clean === '') {
            return;
        }

        $theme->forceFill([
            'last_error' => mb_substr($clean, 0, 500),
            'last_error_at' => now(),
        ])->save();
    }
}
