// node --test themes/_kit/scope-utilities.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import { scopeSelector } from './scope-utilities.mjs';

const M = ':where([data-dp-themed])';
const CASES = {
    '.flex': `html body :where(.flex),.flex${M}`,
    '.md\\:hidden': `html body :where(.md\\:hidden),.md\\:hidden${M}`,
    '.hover\\:x:hover': `html body :where(.hover\\:x:hover),.hover\\:x${M}:hover`,
    '.group:hover .group-hover\\:x': `html body :where(.group:hover .group-hover\\:x),.group:hover .group-hover\\:x${M}`,
    '.dark\\:x:is(.dark *)': `html body :where(.dark\\:x:is(.dark *)),.dark\\:x${M}:is(.dark *)`,
    ':is(.dark .dark\\:x)': `html body :where(:is(.dark .dark\\:x)),:is(.dark .dark\\:x${M})`,
    '.space-y-1 > :not([hidden]) ~ :not([hidden])':
        `html body :where(.space-y-1 > :not([hidden]) ~ :not([hidden])),.space-y-1${M} > :not([hidden]) ~ :not([hidden])`,
    '.before\\:x::before': `html body :where(.before\\:x)::before,.before\\:x${M}::before`,
};

for (const [input, expected] of Object.entries(CASES)) {
    test(input, () => assert.equal(scopeSelector(input), expected));
}
