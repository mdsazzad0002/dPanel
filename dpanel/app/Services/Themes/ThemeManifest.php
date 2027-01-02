<?php

namespace App\Services\Themes;

use App\Models\Theme;
use App\Services\Extensions\ExtensionManifest;
use Illuminate\Validation\ValidationException;

/**
 * A validated `theme.json` manifest (Theme API v1).
 *
 * Unknown keys are rejected so a package written for a newer format does not
 * silently install in a half-understood state.
 */
final class ThemeManifest
{
    public const MAX_BYTES = 65536;

    private const KEYS = [
        'id',
        'name',
        'version',
        'api',
        'panel',
        'description',
        'author',
        'homepage',
        'license',
        'screenshot',
        'color_modes',
        'design',
        'entry',
        'provides',
    ];

    private const RESERVED_IDS = [
        Theme::BUILTIN_DEFAULT,
        'staging',
        'assets',
        'api',
        'system',
        'themes',
        'admin',
    ];

    private const ID_PATTERN = '/^[a-z0-9][a-z0-9-]{1,62}$/';

    private const VERSION_PATTERN = '/^\d{1,5}\.\d{1,5}\.\d{1,5}(?:-[0-9A-Za-z.-]{1,20})?$/';

    private const SCREENSHOT_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'avif'];

    private const KNOWN_PROVIDES = [
        'skin',
        'layouts.authenticated',
        'layouts.admin',
        'layouts.reseller',
        'layouts.user',
        'layouts.guest',
        'layouts.legal',
        'parts.sidebar',
        'parts.topbar',
        'parts.footer',
        'pages.dashboard',
        'pages.*',
    ];

    /**
     * @param  list<string>  $colorModes
     * @param  list<string>  $provides
     * @param  array<string, mixed>  $raw
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly int $api,
        public readonly ?string $panel,
        public readonly ?string $description,
        public readonly ?string $author,
        public readonly ?string $homepage,
        public readonly ?string $license,
        public readonly ?string $screenshot,
        public readonly array $colorModes,
        public readonly ?string $entryCss,
        public readonly ?string $entryJs,
        public readonly array $provides,
        public readonly array $raw,
    ) {}

    /**
     * @throws ValidationException with problems grouped under `theme`
     */
    public static function parse(string $json, string $panelVersion = '', bool $allowBuiltinDefault = false): self
    {
        $fail = static fn (array $messages) => ValidationException::withMessages(['theme' => $messages]);

        if (strlen($json) > self::MAX_BYTES) {
            throw $fail(['theme.json is larger than 64 KB.']);
        }

        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw $fail(['theme.json is not valid JSON: '.$e->getMessage().'.']);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw $fail(['theme.json must be a JSON object.']);
        }

        $errors = [];
        foreach (array_diff(array_keys($data), self::KEYS) as $unknown) {
            $errors[] = "{$unknown}: unknown key in theme.json.";
        }

        $id = self::text($data, 'id', 64, true, $errors);
        if ($id !== null) {
            if (! preg_match(self::ID_PATTERN, $id)) {
                $errors[] = 'id: must be 2 to 63 lowercase letters, digits, or hyphens (e.g. "aurora-glass").';
            } elseif (! $allowBuiltinDefault && in_array($id, self::RESERVED_IDS, true)) {
                $errors[] = "id: \"{$id}\" is a reserved theme identifier and cannot be uploaded.";
            }
        }

        $name = self::text($data, 'name', 80, true, $errors);
        if ($name !== null && preg_match('/[<>]/', $name)) {
            $errors[] = 'name: must not contain < or > characters.';
        }

        $version = self::text($data, 'version', 32, true, $errors);
        if ($version !== null && ! preg_match(self::VERSION_PATTERN, $version)) {
            $errors[] = 'version: must be a semantic version such as "1.0.0".';
        }

        $apiRaw = $data['api'] ?? null;
        $supportedApi = (int) config('dpanel.themes.api_version', Theme::SUPPORTED_API_VERSION);
        $api = is_int($apiRaw) ? $apiRaw : 0;
        if (! is_int($apiRaw) || $api !== $supportedApi) {
            $errors[] = "api: must be {$supportedApi} (this dPanel installation supports Theme API v{$supportedApi}).";
        }

        $panel = self::text($data, 'panel', 100, false, $errors);
        if ($panel !== null) {
            $range = ExtensionManifest::parseRange($panel);
            if ($range === null) {
                $errors[] = 'panel: write a version constraint such as ">=1.0.0" or ">=1.0 <2.0".';
            } elseif ($panelVersion !== '' && ! ExtensionManifest::satisfies($range, $panelVersion)) {
                $errors[] = "panel: this theme requires dPanel {$panel}, but this server runs {$panelVersion}.";
            }
        }

        $description = self::text($data, 'description', 500, false, $errors);
        $author = self::text($data, 'author', 100, false, $errors);
        $license = self::text($data, 'license', 64, false, $errors);

        $homepage = self::text($data, 'homepage', 255, false, $errors);
        if ($homepage !== null && ! self::isSafeHttpUrl($homepage)) {
            $errors[] = 'homepage: must be a valid https:// or http:// URL.';
        }

        $screenshot = self::relativePath($data, 'screenshot', false, $errors);
        if ($screenshot !== null) {
            $ext = strtolower(pathinfo($screenshot, PATHINFO_EXTENSION));
            if (! in_array($ext, self::SCREENSHOT_EXTENSIONS, true)) {
                $errors[] = 'screenshot: must be a png, jpg, jpeg, webp, gif, or avif image.';
            }
        }

        $colorModes = ['light', 'dark'];
        if (array_key_exists('color_modes', $data)) {
            $modes = $data['color_modes'];
            if (! is_array($modes) || ! array_is_list($modes) || $modes === []) {
                $errors[] = 'color_modes: must be a non-empty list containing "light", "dark", or both.';
            } else {
                $invalid = array_filter($modes, fn ($m) => ! is_string($m) || ! in_array($m, ['light', 'dark'], true));
                if ($invalid !== []) {
                    $errors[] = 'color_modes: only "light" and "dark" are allowed.';
                } else {
                    $colorModes = array_values(array_unique($modes));
                }
            }
        }

        // Built into dist/theme.css by the theme CLI; checked here so a typo is reported.
        if (array_key_exists('design', $data)) {
            $design = $data['design'];
            if (! is_array($design) || ($design !== [] && array_is_list($design))) {
                $errors[] = 'design: must be an object such as {"primary": "#0d9488"}.';
            } else {
                foreach (array_diff(array_keys($design), ['primary']) as $unknownDesign) {
                    $errors[] = "design.{$unknownDesign}: unknown key (only \"primary\" is supported).";
                }
                if (array_key_exists('primary', $design)
                    && (! is_string($design['primary']) || ! preg_match('/^#[0-9a-f]{6}$/iD', $design['primary']))) {
                    $errors[] = 'design.primary: must be a colour such as "#0d9488".';
                }
            }
        }

        $entryCss = null;
        $entryJs = null;
        if (! array_key_exists('entry', $data) || ! is_array($data['entry']) || array_is_list($data['entry'])) {
            $errors[] = 'entry: must be an object specifying "css" and/or "js".';
        } else {
            $entry = $data['entry'];
            foreach (array_diff(array_keys($entry), ['css', 'js']) as $unknownEntry) {
                $errors[] = "entry.{$unknownEntry}: unknown entry key (only \"css\" and \"js\" are supported).";
            }
            $entryCss = self::relativePath($entry, 'css', false, $errors, 'entry.css');
            if ($entryCss !== null && strtolower(pathinfo($entryCss, PATHINFO_EXTENSION)) !== 'css') {
                $errors[] = 'entry.css: must point to a .css file.';
            }
            $entryJs = self::relativePath($entry, 'js', false, $errors, 'entry.js');
            if ($entryJs !== null && ! in_array(strtolower(pathinfo($entryJs, PATHINFO_EXTENSION)), ['js', 'mjs'], true)) {
                $errors[] = 'entry.js: must point to a .js or .mjs file.';
            }
            if (! $allowBuiltinDefault && $entryCss === null && $entryJs === null) {
                $errors[] = 'entry: provide at least one of "css" or "js".';
            }
        }

        $provides = [];
        if (array_key_exists('provides', $data)) {
            if (! is_array($data['provides']) || ! array_is_list($data['provides'])) {
                $errors[] = 'provides: must be a list of capability names.';
            } else {
                foreach ($data['provides'] as $cap) {
                    if (! is_string($cap) || (! in_array($cap, self::KNOWN_PROVIDES, true) && ! preg_match('/^pages\.[A-Za-z0-9._\/-]+$/', $cap))) {
                        $errors[] = 'provides: unknown capability "'.(is_scalar($cap) ? (string) $cap : gettype($cap)).'".';
                    } else {
                        $provides[] = $cap;
                    }
                }
                $provides = array_values(array_unique($provides));
            }
        } elseif ($entryCss !== null) {
            $provides[] = 'skin';
        }

        if ($errors !== []) {
            throw $fail($errors);
        }

        return new self(
            id: (string) $id,
            name: (string) $name,
            version: (string) $version,
            api: $api,
            panel: $panel,
            description: $description,
            author: $author,
            homepage: $homepage,
            license: $license,
            screenshot: $screenshot,
            colorModes: $colorModes,
            entryCss: $entryCss,
            entryJs: $entryJs,
            provides: $provides,
            raw: $data,
        );
    }

    public static function panelSatisfies(?string $constraint, string $panelVersion): bool
    {
        if ($constraint === null || trim($constraint) === '' || trim($panelVersion) === '') {
            return true;
        }
        $range = ExtensionManifest::parseRange($constraint);

        return $range !== null && ExtensionManifest::satisfies($range, $panelVersion);
    }

    /**
     * Normalize and validate a package-relative path (no traversal, no leading slash, no backslashes).
     */
    public static function sanitizeRelativePath(string $path): ?string
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return null;
        }
        if (str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return null;
        }

        $segments = explode('/', $path);
        $clean = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            $clean[] = $segment;
        }

        return $clean !== [] ? implode('/', $clean) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $errors
     */
    private static function text(array $data, string $key, int $maxLength, bool $required, array &$errors): ?string
    {
        if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
            if ($required) {
                $errors[] = "{$key}: required.";
            }

            return null;
        }
        if (! is_string($data[$key])) {
            $errors[] = "{$key}: must be a string.";

            return null;
        }
        $value = trim($data[$key]);
        if ($value === '') {
            if ($required) {
                $errors[] = "{$key}: required.";
            }

            return null;
        }
        if (mb_strlen($value) > $maxLength) {
            $errors[] = "{$key}: must be at most {$maxLength} characters.";

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $errors
     */
    private static function relativePath(array $data, string $key, bool $required, array &$errors, ?string $label = null): ?string
    {
        $label ??= $key;
        $value = self::text($data, $key, 255, $required, $errors);
        if ($value === null) {
            return null;
        }
        $clean = self::sanitizeRelativePath($value);
        if ($clean === null) {
            $errors[] = "{$label}: must be a safe relative path inside the theme package.";

            return null;
        }

        return $clean;
    }

    private static function isSafeHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['https', 'http'], true) && ! empty($parts['host']);
    }
}
