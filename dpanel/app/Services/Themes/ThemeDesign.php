<?php

namespace App\Services\Themes;

/**
 * Checks the `design` block of theme.json. The theme CLI turns that block into
 * dist/theme.css and dist/theme.js, so this only reports what the CLI would
 * refuse. The rules are those of themes/_kit/design.mjs, and design-cases.json
 * next to it is run against both.
 */
final class ThemeDesign
{
    private const GROUPS = [
        'background' => ['light', 'dark', 'pattern', 'image'],
        'icons' => ['style', 'color', 'variant', 'menu'],
        'layout' => ['navigation', 'sidebar_width', 'content', 'density'],
    ];

    private const KEYS = ['primary', 'radius', 'sidebar', 'topbar', 'active', 'cards', 'background', 'icons', 'layout'];

    private const COLOURS = ['primary', 'background.light', 'background.dark'];

    private const BARS = ['sidebar', 'topbar'];

    private const TONES = ['light', 'dark', 'primary'];

    private const OPTIONS = [
        'radius' => ['none', 'small', 'medium', 'large'],
        'active' => ['soft', 'bar', 'solid'],
        'cards' => ['outline', 'shadow', 'flat'],
        'background.pattern' => ['none', 'dots', 'grid', 'glow'],
        'icons.style' => ['tile', 'outline', 'solid', 'plain'],
        'icons.color' => ['auto', 'neutral', 'primary'],
        'icons.variant' => ['line', 'fill'],
        'layout.navigation' => ['left', 'right', 'top'],
        'layout.sidebar_width' => ['narrow', 'normal', 'wide'],
        'layout.content' => ['full', 'boxed'],
        'layout.density' => ['normal', 'compact'],
    ];

    private const MAX_MENU_ICONS = 200;

    /**
     * @return list<string> problems, empty when the design is fine
     */
    public static function errors(mixed $design): array
    {
        if (! self::isObject($design)) {
            return ['design: must be an object such as {"primary": "#0d9488"}.'];
        }

        $errors = self::unknownKeys($design, self::KEYS, 'design');
        foreach (self::GROUPS as $group => $keys) {
            if (! array_key_exists($group, $design)) {
                continue;
            }
            if (! self::isObject($design[$group])) {
                $errors[] = "design.{$group}: must be an object.";
                unset($design[$group]);
            } else {
                array_push($errors, ...self::unknownKeys($design[$group], $keys, "design.{$group}"));
            }
        }

        foreach (self::COLOURS as $path) {
            if (self::has($design, $path, $value) && (! is_string($value) || ! preg_match('/^#[0-9a-f]{6}$/iD', $value))) {
                $errors[] = "design.{$path}: must be a colour such as \"#0d9488\".";
            }
        }
        foreach (self::BARS as $bar) {
            if (self::has($design, $bar, $value) && ! in_array($value, self::TONES, true) && ! self::isDarkColour($value)) {
                $errors[] = "design.{$bar}: must be one of ".implode(', ', self::TONES).', or a dark colour such as "#1f2d4d".';
            }
        }
        foreach (self::OPTIONS as $path => $allowed) {
            if (self::has($design, $path, $value) && ! in_array($value, $allowed, true)) {
                $errors[] = "design.{$path}: must be one of ".implode(', ', $allowed).'.';
            }
        }
        if (self::has($design, 'background.image', $image) && ! self::isFile($image, '/\.(png|jpe?g|webp|avif|svg)$/iD')) {
            $errors[] = 'design.background.image: must be a png, jpg, webp, avif or svg file inside the theme, such as "images/background.webp".';
        }
        if (self::has($design, 'icons.menu', $menu)) {
            array_push($errors, ...self::menuErrors($menu));
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function menuErrors(mixed $menu): array
    {
        if (! self::isObject($menu)) {
            return ['design.icons.menu: must be an object such as {"dashboard": "bi-house"}.'];
        }
        if (count($menu) > self::MAX_MENU_ICONS) {
            return ['design.icons.menu: at most '.self::MAX_MENU_ICONS.' icons.'];
        }

        $errors = [];
        foreach ($menu as $key => $icon) {
            if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/D', (string) $key)) {
                $errors[] = "design.icons.menu: \"{$key}\" is not a menu item name.";
            } elseif (! (is_string($icon) && preg_match('/^bi-[a-z0-9]+(-[a-z0-9]+)*$/D', $icon)) && ! self::isFile($icon, '/\.svg$/iD')) {
                $errors[] = "design.icons.menu.{$key}: must be a Bootstrap icon such as \"bi-house\" or an .svg file inside the theme.";
            }
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private static function unknownKeys(array $data, array $allowed, string $prefix): array
    {
        return array_map(
            fn ($key) => "{$prefix}.{$key}: unknown key (supported: ".implode(', ', $allowed).').',
            array_values(array_diff(array_map('strval', array_keys($data)), $allowed)),
        );
    }

    /**
     * @param  array<array-key, mixed>  $design
     */
    private static function has(array $design, string $path, mixed &$value): bool
    {
        $value = $design;
        foreach (explode('.', $path) as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return false;
            }
            $value = $value[$key];
        }

        return true;
    }

    // An empty JSON object and an empty list both arrive as [].
    private static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /** White text on it has a contrast of at least 4.5 (WCAG AA). */
    private static function isDarkColour(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
            return false;
        }
        [$red, $green, $blue] = array_map(function (string $part): float {
            $channel = hexdec($part) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($value, 1), 2));

        return 1.05 / (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue + 0.05) >= 4.5;
    }

    private static function isFile(mixed $value, string $type): bool
    {
        return is_string($value)
            && strlen($value) <= 255
            && preg_match('/^(?!.*(^|\/)\.)[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/D', $value)
            && preg_match($type, $value);
    }
}
