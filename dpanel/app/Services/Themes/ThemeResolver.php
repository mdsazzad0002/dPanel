<?php

namespace App\Services\Themes;

use App\Models\Theme;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves the active theme for a request/user with automatic fallback:
 *   safe_mode (?theme=default) -> built-in default
 *   user.ui_theme              -> server default -> built-in default
 *
 * Also verifies API version, panel version constraint, and on-disk entry files
 * so a broken or partially deleted theme never locks users out of the panel.
 */
class ThemeResolver
{
    public function __construct(private readonly ThemeManager $manager) {}

    /**
     * @return array{
     *   slug: string,
     *   name: string,
     *   version: string,
     *   release: string,
     *   api_version: int,
     *   is_builtin: bool,
     *   css_url: string|null,
     *   js_url: string|null,
     *   screenshot_url: string|null,
     *   color_modes: list<string>,
     *   provides: list<string>,
     *   safe_mode: bool,
     *   fallback: bool,
     *   user_selection: string|null
     * }
     */
    public function forUser(?User $user, bool $forceDefault = false): array
    {
        $userSelection = $user?->ui_theme ?: null;

        if ($forceDefault || ! $this->hasThemesTable()) {
            return $this->builtinPayload($forceDefault, false, $userSelection);
        }

        $fellBack = false;

        if ($userSelection !== null) {
            if ($userSelection === Theme::BUILTIN_DEFAULT) {
                $default = Theme::query()->where('slug', Theme::BUILTIN_DEFAULT)->first();

                return $default
                    ? $this->toPayload($default, false, false, $userSelection)
                    : $this->builtinPayload(false, false, $userSelection);
            }

            $selected = Theme::query()->where('slug', $userSelection)->first();
            if ($selected && $this->isUsable($selected)) {
                return $this->toPayload($selected, false, false, $userSelection);
            }
            $fellBack = true;
        }

        $serverDefault = Theme::query()->where('is_default', true)->first();
        if ($serverDefault && $this->isUsable($serverDefault)) {
            return $this->toPayload($serverDefault, false, $fellBack, $userSelection);
        }

        if ($serverDefault && ! $serverDefault->isBuiltinDefault()) {
            $fellBack = true;
        }

        $builtin = Theme::query()->where('slug', Theme::BUILTIN_DEFAULT)->first();

        return $builtin
            ? $this->toPayload($builtin, false, $fellBack, $userSelection)
            : $this->builtinPayload(false, $fellBack, $userSelection);
    }

    /**
     * Whether a theme record is enabled, API/panel-compatible, and has all
     * declared entry files intact inside its storage directory.
     */
    public function isUsable(Theme $theme): bool
    {
        if ($theme->isBuiltinDefault()) {
            return true;
        }

        if (! $theme->enabled) {
            return false;
        }

        $supportedApi = (int) config('dpanel.themes.api_version', Theme::SUPPORTED_API_VERSION);
        if ($theme->api_version !== $supportedApi) {
            return false;
        }

        if (! ThemeManifest::panelSatisfies($theme->panelConstraint(), (string) config('app.version', ''))) {
            return false;
        }

        $dir = $this->manager->themeDirectory($theme->slug);
        $realDir = realpath($dir);
        if ($realDir === false || ! is_dir($realDir)) {
            return false;
        }

        $entries = array_filter([$theme->entryCss(), $theme->entryJs()]);
        if ($entries === []) {
            return false;
        }

        foreach ($entries as $rel) {
            $clean = ThemeManifest::sanitizeRelativePath($rel);
            if ($clean === null) {
                return false;
            }
            $resolved = realpath($realDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean));
            if ($resolved === false || ! is_file($resolved) || ! str_starts_with($resolved, rtrim($realDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build a relative immutable asset URL `/themes/{slug}/{version}-{checksum8}/{path}`.
     */
    public function assetUrl(Theme $theme, string $relativePath): string
    {
        $clean = ThemeManifest::sanitizeRelativePath($relativePath);
        if ($clean === null) {
            throw new \InvalidArgumentException("Invalid theme asset path: {$relativePath}");
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $clean)));

        return '/themes/'.rawurlencode($theme->slug).'/'.rawurlencode($theme->releaseTag()).'/'.$encodedPath;
    }

    public function screenshotUrl(Theme $theme): ?string
    {
        if ($theme->isBuiltinDefault()) {
            return null;
        }
        $screenshot = $theme->screenshotPath();
        if ($screenshot === null) {
            return null;
        }
        $dir = realpath($this->manager->themeDirectory($theme->slug));
        if ($dir === false) {
            return null;
        }
        $resolved = realpath($dir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $screenshot));
        if ($resolved === false || ! is_file($resolved) || ! str_starts_with($resolved, rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $this->assetUrl($theme, $screenshot);
    }

    /** @return array<string, mixed> */
    public function toPayload(Theme $theme, bool $safeMode, bool $fallback, ?string $userSelection): array
    {
        $isBuiltin = $theme->isBuiltinDefault();
        $css = ! $isBuiltin ? $theme->entryCss() : null;
        $js = ! $isBuiltin ? $theme->entryJs() : null;

        return [
            'slug' => $theme->slug,
            'name' => $theme->name,
            'version' => $theme->version,
            'release' => $theme->releaseTag(),
            'api_version' => $theme->api_version,
            'is_builtin' => $isBuiltin,
            'css_url' => $css !== null ? $this->assetUrl($theme, $css) : null,
            'js_url' => $js !== null ? $this->assetUrl($theme, $js) : null,
            'screenshot_url' => $this->screenshotUrl($theme),
            'color_modes' => $theme->colorModes(),
            'provides' => $theme->provides(),
            'safe_mode' => $safeMode,
            'fallback' => $fallback,
            'user_selection' => $userSelection,
        ];
    }

    /** @return array<string, mixed> */
    private function builtinPayload(bool $safeMode, bool $fallback, ?string $userSelection): array
    {
        return [
            'slug' => Theme::BUILTIN_DEFAULT,
            'name' => 'dPanel Default',
            'version' => '1.0.0',
            'release' => '1.0.0-builtin',
            'api_version' => Theme::SUPPORTED_API_VERSION,
            'is_builtin' => true,
            'css_url' => null,
            'js_url' => null,
            'screenshot_url' => null,
            'color_modes' => ['light', 'dark'],
            'provides' => ['skin', 'layouts.authenticated', 'layouts.guest'],
            'safe_mode' => $safeMode,
            'fallback' => $fallback,
            'user_selection' => $userSelection,
        ];
    }

    private function hasThemesTable(): bool
    {
        try {
            return Schema::hasTable('themes');
        } catch (\Throwable) {
            return false;
        }
    }
}
