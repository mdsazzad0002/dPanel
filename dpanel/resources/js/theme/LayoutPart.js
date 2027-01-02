import { h } from 'vue';
import ThemeBoundary from './ThemeBoundary.vue';
import { getPartOverride } from './registry';

/**
 * One replaceable piece of the built-in signed-in layout: the active theme's
 * `parts/<Name>.vue` when it has one, else `fallback`. Both get the same slots,
 * so a theme can rearrange the panel's own menu, search and actions.
 */
const LayoutPart = ({ name, fallback }, { slots }) => {
    const part = getPartOverride(name);
    if (!part) {
        return h(fallback, null, slots);
    }

    return h(ThemeBoundary, { label: `parts.${name}` }, {
        default: () => h(part, null, slots),
        fallback: () => h(fallback, null, slots),
    });
};

LayoutPart.props = { name: { type: String, required: true }, fallback: { type: Object, required: true } };

export default LayoutPart;
