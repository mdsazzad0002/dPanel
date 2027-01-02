<?php

namespace App\Http\Controllers;

use App\Models\Theme;
use App\Services\Themes\ThemeManager;
use App\Services\Themes\ThemeManifest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Publicly serves static assets for installed themes from storage/app/themes/
 * or dpanel/themes/ (both outside public/) at `/themes/{slug}/{release}/{path}`.
 *
 * Public on purpose so both the unauthenticated login page (GuestLayout) and
 * authenticated panel routes (`/dpt{token}/...`) can load theme CSS, JS, fonts,
 * images and screenshots without session overhead or CSRF conflicts.
 */
class ThemeAssetController extends Controller
{
    private const MIME_TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'map' => 'application/json; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];

    public function __construct(private readonly ThemeManager $manager) {}

    public function show(string $slug, string $release, string $path): BinaryFileResponse
    {
        if ($slug === Theme::BUILTIN_DEFAULT || ! preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $slug)) {
            abort(404);
        }

        $theme = Theme::query()->where('slug', $slug)->first();
        if (! $theme || ! $theme->enabled || $theme->isBuiltinDefault()) {
            abort(404);
        }

        $clean = ThemeManifest::sanitizeRelativePath($path);
        if ($clean === null || strtolower($clean) === 'theme.json') {
            abort(404);
        }

        // Security boundary: source files (src/, node_modules/, package.json,
        // vite.config.js, release/) living beside dist/ in dpanel/themes/<slug>/
        // must never be served publicly. Only `dist/*`, declared entry files,
        // and the declared `screenshot` are exposed.
        $allowedRootFiles = array_values(array_filter([
            $theme->entryCss(),
            $theme->entryJs(),
            $theme->screenshotPath(),
        ]));
        $isAllowedPath = str_starts_with($clean, 'dist/')
            || in_array($clean, $allowedRootFiles, true);

        if (! $isAllowedPath) {
            abort(404);
        }

        foreach (explode('/', $clean) as $segment) {
            if (str_starts_with($segment, '.')) {
                abort(404);
            }
        }

        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (! array_key_exists($ext, self::MIME_TYPES)) {
            abort(404);
        }

        $realRoot = realpath($this->manager->themeDirectory($theme->slug));
        if ($realRoot === false || ! is_dir($realRoot)) {
            abort(404);
        }

        $candidate = $realRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_link($candidate)) {
            abort(404);
        }

        $resolved = realpath($candidate);
        if ($resolved === false
            || ! is_file($resolved)
            || ! str_starts_with($resolved, rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $isCurrentRelease = hash_equals($theme->releaseTag(), $release);

        $headers = [
            'Content-Type' => self::MIME_TYPES[$ext],
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => $isCurrentRelease
                ? 'public, max-age=31536000, immutable'
                : 'no-cache, must-revalidate',
        ];

        if ($ext === 'svg') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($resolved, $headers);
    }
}
