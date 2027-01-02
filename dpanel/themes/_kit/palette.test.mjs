// node --test themes/_kit/palette.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import { buildPalette, contrast, designCss } from './palette.mjs';

const COLORS = ['#0d9488', '#4f46e5', '#dc2626', '#facc15', '#00ff00', '#ffffff', '#000000', '#808080', '#1e1b4b', '#ec4899'];
const ORDER = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const DARK_CARD = [15, 23, 42];

test('a colour that is readable under white text is kept exactly', () => {
    const { shades, adjusted } = buildPalette('#4f46e5');
    assert.deepEqual(shades[600], [79, 70, 229]);
    assert.equal(adjusted, false);
    assert.equal(buildPalette('#facc15').adjusted, true);
});

for (const color of COLORS) {
    test(`${color} gives a readable palette from light to dark`, () => {
        const { shades } = buildPalette(color);
        assert.ok(contrast(shades[600], [255, 255, 255]) >= 4.5, 'white text on a button');
        assert.ok(contrast(shades[400], DARK_CARD) >= 4.5, 'link on a dark card');
        assert.ok(contrast(shades[700], shades[50]) >= 4.5, 'dark text on a light badge');
        const light = ORDER.map((shade) => contrast(shades[shade], [0, 0, 0]));
        light.slice(1).forEach((value, i) => assert.ok(value <= light[i], `${ORDER[i + 1]} is not darker than ${ORDER[i]}`));
        assert.ok(Object.values(shades).flat().every((v) => Number.isInteger(v) && v >= 0 && v <= 255));
    });
}

test('primary drives both blue and indigo, and no design gives no css', () => {
    const css = designCss({ primary: '#4f46e5' });
    assert.match(css, /--dp-blue-600: 79 70 229;/);
    assert.match(css, /--dp-indigo-600: 79 70 229;/);
    assert.equal(designCss(undefined), '');
});
