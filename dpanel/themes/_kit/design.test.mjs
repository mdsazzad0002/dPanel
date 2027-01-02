// node --test themes/_kit/design.test.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import postcss from 'postcss';
import { OPTIONS, TONES, designCss, designErrors, designRuntime, designWarnings } from './design.mjs';

const cases = JSON.parse(readFileSync(new URL('./design-cases.json', import.meta.url), 'utf8'));
for (const { name, design, error } of cases) {
    test(`check: ${name}`, () => {
        const errors = designErrors(design);
        if (error === null) assert.deepEqual(errors, []);
        else assert.ok(errors.some((message) => message.includes(error)), JSON.stringify(errors));
    });
}

test('no design, and every default option, give no css', () => {
    assert.equal(designCss(undefined), '');
    assert.equal(designCss({
        radius: 'medium', sidebar: 'light', topbar: 'light', active: 'soft', cards: 'outline', background: { pattern: 'none' },
        icons: { style: 'tile', color: 'auto', variant: 'line' },
        layout: { navigation: 'left', sidebar_width: 'normal', content: 'full', density: 'normal' },
    }), '');
    assert.equal(designRuntime(undefined), null);
});

test('primary drives blue, indigo and the accent', () => {
    const css = designCss({ primary: '#4f46e5' });
    for (const name of ['blue-600', 'indigo-600', 'accent']) assert.match(css, new RegExp(`--dp-${name}: 79 70 229;`));
});

test('every option gives css that parses, with no missing value', () => {
    for (const [path, values] of Object.entries({ ...OPTIONS, sidebar: [...TONES, '#1f2d4d'], topbar: [...TONES, '#1668b8'] })) {
        for (const value of values) {
            const [group, key] = path.split('.');
            const css = designCss({ primary: '#0d9488', ...(key ? { [group]: { [key]: value } } : { [group]: value }) });
            assert.ok(postcss.parse(css).nodes.length);
            assert.doesNotMatch(css, /undefined|NaN|null/, `${path}: ${value}`);
        }
    }
});

test('no variable is defined through itself', () => {
    for (const sidebar of ['dark', 'primary', '#1f2d4d']) {
        postcss.parse(designCss({ sidebar })).walkRules((rule) => {
            const own = new Map();
            rule.walkDecls(/^--/, (decl) => own.set(decl.prop, decl.value.match(/var\((--[a-z0-9-]+)/)?.[1]));
            own.forEach((target, name) => assert.ok(!target || !own.has(target), `${name} reads ${target}`));
        });
    }
});

test('the runtime part carries only what css cannot do', () => {
    const icons = { menuIcons: ['bi-people', 'bi-list-ul'], known: new Set(['bi-people', 'bi-people-fill', 'bi-list-ul']) };
    assert.deepEqual(designRuntime({
        layout: { navigation: 'top' },
        icons: { variant: 'fill', menu: { dashboard: 'bi-house', rules: 'icons/a.svg', billing: 'icons/b.svg', docker: 'icons/a.svg' } },
    }, icons), {
        navigation: 'top',
        menuIcons: { dashboard: 'bi bi-house', rules: 'dp-theme-icon-1', billing: 'dp-theme-icon-2', docker: 'dp-theme-icon-1' },
        iconVariants: { 'bi-people': 'bi-people-fill' },
    });
    assert.equal(designRuntime({ sidebar: 'dark', layout: { navigation: 'right' } }, icons), null);
});

test('warns about unreadable backgrounds and icons that do not exist', () => {
    const warnings = designWarnings({
        primary: '#facc15', background: { light: '#808080', dark: '#777777' }, icons: { menu: { nope: 'bi-nope' } },
    });
    assert.equal(warnings.length, 5);
});

test('the built-in colours reach no other theme', () => {
    const css = readFileSync(new URL('../../resources/css/default-theme.css', import.meta.url), 'utf8');
    postcss.parse(css).walkRules((rule) => rule.selectors.forEach((selector) => assert.match(selector, /^(:root|\.dark)\[data-dp-theme="default"\]/)));
});
