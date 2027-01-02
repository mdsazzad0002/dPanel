/**
 * Keeps a theme's Tailwind classes from changing the panel's own pages.
 *
 * theme.css loads after the panel's stylesheet, so its plain `.flex` would beat
 * the panel's `.md:hidden` everywhere. Elements written in the theme get a
 * marker attribute, and each utility is emitted for
 *   - marked elements, where the theme's classes win as usual, and
 *   - any element at a specificity below every panel class, for class names that
 *     reach an element some other way (a prop, v-html, a render function).
 * CSS the theme author writes by hand is left alone.
 */
import { sep } from 'node:path';
import selectorParser from 'postcss-selector-parser';

const MARK = 'data-dp-themed';
const START = 'dp-utilities-start';
const END = 'dp-utilities-end';

/** Vue template transform: marks elements with classes in the theme's own files. */
export function markThemedElements(themeDir) {
    const ELEMENT = 1;
    const COMPONENT = 1;

    return (node, context) => {
        if (node.type !== ELEMENT || node.tagType > COMPONENT) return;
        if (!context.filename.startsWith(themeDir + sep)) return;
        const styled = node.props.some((prop) => prop.name === 'class'
            || (prop.name === 'bind' && (!prop.arg || prop.arg.content === 'class')));
        if (styled && !node.props.some((prop) => prop.name === MARK)) {
            node.props.push({ type: 6, name: MARK, nameLoc: node.loc, value: undefined, loc: node.loc });
        }
    };
}

/** The utility's own class is the last one; `.dark` or `.group` come before it. */
function lastClass(container) {
    for (const node of [...container.nodes].reverse()) {
        if (node.type === 'class') return node;
        if (node.type === 'pseudo' && node.nodes.length && !container.nodes.some((n) => n.type === 'class')) {
            const inner = lastClass(node.nodes[node.nodes.length - 1]);
            if (inner) return inner;
        }
    }
    return null;
}

const isPseudoElement = (node) => node.type === 'pseudo' && (node.value.startsWith('::') || [':before', ':after'].includes(node.value));

export function scopeSelector(selector) {
    return selectorParser((root) => {
        const scoped = [];
        root.each((sel) => {
            const marked = sel.clone();
            const target = lastClass(marked);
            if (!target) {
                scoped.push(sel.toString().trim());
                return;
            }
            target.parent.insertAfter(target, selectorParser.pseudo({ value: `:where([${MARK}])` }));

            const plain = sel.clone();
            const at = plain.nodes.findIndex(isPseudoElement);
            const tail = at === -1 ? '' : plain.nodes.slice(at).join('');
            const head = (at === -1 ? plain.nodes : plain.nodes.slice(0, at)).join('').trim();
            scoped.push(`html body :where(${head})${tail}`, marked.toString().trim());
        });
        root.removeAll();
        root.append(selectorParser.selector({ nodes: [selectorParser.tag({ value: scoped.join(',') })] }));
    }).processSync(selector);
}

/** Goes before tailwindcss: notes where the generated utilities will be. */
export const markUtilities = () => ({
    postcssPlugin: 'dpanel-mark-utilities',
    Once(root, { Comment, AtRule }) {
        let found = false;
        let hasVariants = false;
        root.walkAtRules('tailwind', (rule) => {
            if (!['utilities', 'variants'].includes(rule.params)) return;
            found = true;
            hasVariants ||= rule.params === 'variants';
            rule.before(new Comment({ text: START }));
            rule.after(new Comment({ text: END }));
        });
        if (found && !hasVariants) {
            // Where Tailwind would put them by itself.
            root.append(new Comment({ text: START }), new AtRule({ name: 'tailwind', params: 'variants' }), new Comment({ text: END }));
        }
    },
});

/** Goes after tailwindcss. */
export const scopeUtilities = () => ({
    postcssPlugin: 'dpanel-scope-utilities',
    OnceExit(root) {
        let inside = false;
        const scope = (rule) => {
            if (rule.parent?.type === 'atrule' && /keyframes$/.test(rule.parent.name)) return;
            rule.selector = scopeSelector(rule.selector);
        };
        for (const node of [...root.nodes]) {
            if (node.type === 'comment' && [START, END].includes(node.text)) {
                inside = node.text === START;
                node.remove();
            } else if (inside && node.type === 'rule') {
                scope(node);
            } else if (inside && node.type === 'atrule') {
                node.walkRules(scope);
            }
        }
    },
});
