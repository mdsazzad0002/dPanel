/**
 * Builds an 11-shade palette from one colour, in OKLCH so the steps look even
 * for every hue. The colour itself becomes shade 600 (the panel's button
 * colour), darkened only when white text on it would be hard to read.
 */
const MIN_CONTRAST = 4.5;
const WHITE = [255, 255, 255];

const toLinear = (v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
const toGamma = (v) => (v <= 0.0031308 ? v * 12.92 : 1.055 * v ** (1 / 2.4) - 0.055);

const hexToRgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

function rgbToOklch(rgb) {
    const [r, g, b] = rgb.map((v) => toLinear(v / 255));
    const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
    const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
    const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
    const A = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
    const B = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;

    return { L: 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s, C: Math.hypot(A, B), h: Math.atan2(B, A) };
}

function oklchToLinear({ L, C, h }) {
    const A = C * Math.cos(h);
    const B = C * Math.sin(h);
    const l = (L + 0.3963377774 * A + 0.2158037573 * B) ** 3;
    const m = (L - 0.1055613458 * A - 0.0638541728 * B) ** 3;
    const s = (L - 0.0894841775 * A - 1.291485548 * B) ** 3;

    return [
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];
}

/** Lowers the chroma until the colour exists in sRGB. */
function oklchToRgb(color) {
    let { C } = color;
    let linear = oklchToLinear(color);
    while (C > 0 && linear.some((v) => v < -0.0005 || v > 1.0005)) {
        C = Math.max(0, C - 0.002);
        linear = oklchToLinear({ ...color, C });
    }

    return linear.map((v) => Math.round(toGamma(Math.min(1, Math.max(0, v))) * 255));
}

const luminance = (rgb) => {
    const [r, g, b] = rgb.map((v) => toLinear(v / 255));

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

export function contrast(a, b) {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

/** `hex` moved to another lightness, with `chroma` as a fraction of its own (or an absolute limit). */
export function tint(hex, L, chroma, maxChroma = 1) {
    const { C, h } = rgbToOklch(hexToRgb(hex));

    return oklchToRgb({ L, C: Math.min(C * chroma, maxChroma), h });
}

export const lightness = (hex) => rgbToOklch(hexToRgb(hex)).L;

export const chroma = (hex) => rgbToOklch(hexToRgb(hex)).C;

export const channels = (hex) => hexToRgb(hex).join(' ');

/** @returns {{ shades: Record<number, number[]>, adjusted: boolean }} RGB channels per shade */
export function buildPalette(hex) {
    const source = hexToRgb(hex);
    const base = rgbToOklch(source);
    let button = source;
    let L6 = base.L;
    while (contrast(button, WHITE) < MIN_CONTRAST) {
        L6 -= 0.004;
        button = oklchToRgb({ ...base, L: L6 });
    }

    // 400 is the link and icon colour in dark mode, so it stays light even for a dark colour.
    const L4 = Math.max(0.71, L6 + 0.12);
    const up = (t) => L4 + (0.975 - L4) * t;
    const end = Math.min(0.28, L6 * 0.55);
    const down = (t) => L6 + (end - L6) * t;
    const steps = {
        50: [up(1), 0.12], 100: [up(0.83), 0.25], 200: [up(0.64), 0.42], 300: [up(0.38), 0.68],
        400: [L4, 0.9], 500: [L6 + (L4 - L6) * 0.45, 1],
        700: [down(0.22), 0.92], 800: [down(0.46), 0.78], 900: [down(0.63), 0.65], 950: [end, 0.5],
    };
    const shades = Object.fromEntries(
        Object.entries(steps).map(([shade, [L, chroma]]) => [shade, oklchToRgb({ L, C: base.C * chroma, h: base.h })]),
    );
    shades[600] = button;

    return { shades, adjusted: button !== source };
}
