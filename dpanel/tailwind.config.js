import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Channels live in resources/css/palette.css + resources/css/theme-tokens.css.
const TOKEN_SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const TOKEN_PALETTES = [
    'slate', 'gray', 'blue', 'indigo', 'violet', 'purple', 'sky', 'cyan',
    'teal', 'emerald', 'green', 'amber', 'orange', 'red', 'rose', 'pink',
];

const cssVarScale = (name) => Object.fromEntries(
    TOKEN_SHADES.map((shade) => [shade, `rgb(var(--dp-${name}-${shade}) / <alpha-value>)`]),
);

const themeColors = Object.fromEntries(
    TOKEN_PALETTES.map((name) => [name, cssVarScale(name)]),
);

// Single colours from theme-tokens.css, set as a group by a theme's main colour.
const accentColors = Object.fromEntries(
    ['accent', 'accent-2', 'accent-hover', 'accent-2-hover', 'on-accent', 'accent-soft', 'accent-pale', 'link', 'glow', 'hero']
        .map((name) => [name, `rgb(var(--dp-${name}) / <alpha-value>)`]),
);

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/navigation/*.js',
    ],

    theme: {
        extend: {
            colors: { ...themeColors, ...accentColors },
            backgroundColor: {
                white: 'rgb(var(--dp-surface) / <alpha-value>)',
            },
            borderRadius: {
                sm: 'var(--dp-radius-sm, 0.125rem)',
                DEFAULT: 'var(--dp-radius, 0.25rem)',
                md: 'var(--dp-radius-md, 0.375rem)',
                lg: 'var(--dp-radius-lg, 0.5rem)',
                xl: 'var(--dp-radius-xl, 0.75rem)',
                '2xl': 'var(--dp-radius-2xl, 1rem)',
                '3xl': 'var(--dp-radius-3xl, 1.5rem)',
            },
            boxShadow: {
                sm: 'var(--dp-shadow-sm, 0 1px 2px 0 rgb(0 0 0 / 0.05))',
                DEFAULT: 'var(--dp-shadow, 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1))',
                md: 'var(--dp-shadow-md, 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1))',
                lg: 'var(--dp-shadow-lg, 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1))',
                xl: 'var(--dp-shadow-xl, 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1))',
                '2xl': 'var(--dp-shadow-2xl, 0 25px 50px -12px rgb(0 0 0 / 0.25))',
            },
            fontFamily: {
                sans: ['var(--dp-font-sans, Figtree)', ...defaultTheme.fontFamily.sans],
                mono: ['var(--dp-font-mono, ui-monospace)', ...defaultTheme.fontFamily.mono],
            },
        },
    },

    plugins: [forms],
};
