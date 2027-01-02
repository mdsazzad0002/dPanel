<script setup>
import { computed } from 'vue';

// A small drawing of a theme from `design` in its theme.json, for themes without a screenshot.
const props = defineProps({
    design: { type: Object, required: true },
    dark: { type: Boolean, default: false },
    slug: { type: String, required: true },
});

const primary = computed(() => props.design.primary ?? '#3261c4');
const navigation = computed(() => props.design.layout?.navigation ?? 'left');
const wide = computed(() => props.design.layout?.content !== 'boxed');
const radius = computed(() => ({ none: 0, small: 2, large: 8 }[props.design.radius] ?? 4));

const colors = computed(() => {
    const background = props.design.background ?? {};
    const page = props.dark ? (background.dark ?? '#020617') : (background.light ?? '#ebeff4');
    const card = props.dark ? `color-mix(in srgb, ${page} 93%, white)` : '#fbfcfd';
    const line = props.dark ? 'rgb(255 255 255 / 0.1)' : 'rgb(15 23 42 / 0.1)';
    const isDark = (tone) => props.dark || Boolean(tone && tone !== 'light');
    const bar = (tone) => {
        if (tone === 'primary') return `color-mix(in srgb, ${primary.value} ${props.dark ? 30 : 62}%, #0b1020)`;
        if (props.dark || !isDark(tone)) return card;
        return tone === 'dark' ? '#151922' : tone;
    };
    const { sidebar, topbar } = props.design;

    return {
        page, card, line, menu: bar(sidebar), top: bar(topbar),
        text: props.dark ? 'rgb(255 255 255 / 0.75)' : 'rgb(15 23 42 / 0.7)',
        muted: props.dark ? 'rgb(255 255 255 / 0.2)' : 'rgb(15 23 42 / 0.15)',
        menuLogo: isDark(sidebar) && sidebar && sidebar !== 'light' ? '#fff' : primary.value,
        topText: isDark(topbar) ? 'rgb(255 255 255 / 0.35)' : 'rgb(15 23 42 / 0.15)',
        menuText: isDark(sidebar) ? 'rgb(255 255 255 / 0.3)' : 'rgb(15 23 42 / 0.2)',
    };
});

const pattern = computed(() => {
    const ink = props.dark ? 'rgb(255 255 255 / 0.09)' : 'rgb(15 23 42 / 0.09)';
    return {
        dots: { backgroundImage: `radial-gradient(${ink} 1px, transparent 1.4px)`, backgroundSize: '9px 9px' },
        grid: { backgroundImage: `linear-gradient(${ink} 1px, transparent 1px), linear-gradient(90deg, ${ink} 1px, transparent 1px)`, backgroundSize: '16px 16px' },
        glow: { backgroundImage: `radial-gradient(80% 60% at 20% 0, color-mix(in srgb, ${primary.value} 28%, transparent), transparent)` },
    }[props.design.background?.pattern] ?? {};
});

const GROUP_COLORS = ['#10b981', '#0ea5e9', '#8b5cf6', '#f59e0b', '#06b6d4', '#ef4444'];
const iconStyle = (index) => {
    const { color = 'auto', style = 'tile' } = props.design.icons ?? {};
    const ink = color === 'primary' ? primary.value : color === 'neutral' ? colors.value.text : GROUP_COLORS[index % GROUP_COLORS.length];
    const box = {
        solid: { background: ink },
        outline: { boxShadow: `inset 0 0 0 1px ${ink}` },
        plain: { background: ink, transform: 'scale(0.55)' },
        tile: { background: `color-mix(in srgb, ${ink} 24%, transparent)` },
    }[style];

    return { borderRadius: `${Math.min(radius.value, 5)}px`, ...box };
};
const activeStyle = computed(() => {
    const corner = `${Math.min(radius.value, 5)}px`;
    if (props.design.active === 'bar') return { boxShadow: `inset 2px 0 0 ${primary.value}` };
    if (props.design.active === 'solid') return { background: props.design.sidebar === 'primary' ? '#fff' : primary.value, borderRadius: corner };
    return { background: `color-mix(in srgb, ${primary.value} 30%, transparent)`, borderRadius: corner };
});
const cardStyle = computed(() => ({ background: colors.value.card, borderRadius: `${radius.value + 2}px`, boxShadow: `inset 0 0 0 1px ${colors.value.line}` }));
</script>

<template>
    <div
        class="flex h-full w-full overflow-hidden"
        :class="{ 'flex-row-reverse': navigation === 'right', 'flex-col': navigation === 'top' }"
        :style="{ background: colors.page }"
        :data-theme-preview="slug"
        aria-hidden="true"
    >
        <div v-if="navigation === 'top'" class="flex h-[16%] shrink-0 items-center gap-2 px-3" :style="{ background: colors.menu, boxShadow: `0 1px 0 ${colors.line}` }">
            <span class="h-2 w-8 rounded-full" :style="{ background: primary }"></span>
            <span v-for="n in 6" :key="n" class="h-1.5 w-6 rounded-full" :style="{ background: colors.menuText }"></span>
        </div>
        <div v-else class="flex w-[23%] shrink-0 flex-col gap-[7px] px-2.5 pt-3" :style="{ background: colors.menu, boxShadow: `0 0 0 1px ${colors.line}` }">
            <span class="mb-1 h-2 w-3/5 rounded-full" :style="{ background: colors.menuLogo }"></span>
            <span v-for="n in 7" :key="n" class="flex h-3 items-center gap-1.5 px-1" :style="n === 1 ? activeStyle : {}">
                <span class="h-2 w-2 shrink-0" :style="iconStyle(n)"></span>
                <span class="h-1 rounded-full" :style="{ background: colors.menuText, width: `${70 - (n % 3) * 14}%` }"></span>
            </span>
        </div>

        <div class="relative min-w-0 flex-1">
            <div class="absolute inset-0" :style="pattern"></div>
            <div v-if="navigation !== 'top'" class="relative flex h-[9%] items-center justify-between px-3" :style="{ background: colors.top, boxShadow: `0 1px 0 ${colors.line}` }">
                <span class="h-1.5 w-2/5 rounded-full" :style="{ background: colors.topText }"></span>
                <span class="h-2 w-2 rounded-full" :style="{ background: colors.topText }"></span>
            </div>
            <div :class="[navigation === 'top' ? 'h-full' : 'h-[91%]', !wide && 'mx-auto w-[84%]']" class="relative flex flex-col gap-2 p-3">
                <div class="flex items-center justify-between">
                    <span class="h-2 w-16 rounded-full" :style="{ background: colors.text }"></span>
                    <span class="h-3.5 w-10" :style="{ background: primary, borderRadius: `${Math.min(radius, 7)}px` }"></span>
                </div>
                <div class="grid grid-cols-3 gap-2 p-2.5" :style="cardStyle">
                    <span v-for="n in 6" :key="n" class="flex items-center gap-1.5">
                        <span class="h-3 w-3 shrink-0" :style="iconStyle(n - 1)"></span>
                        <span class="h-1 flex-1 rounded-full" :style="{ background: colors.muted }"></span>
                    </span>
                </div>
                <div class="grid flex-1 grid-cols-[2fr_1fr] gap-2">
                    <span class="flex flex-col gap-1.5 p-2.5" :style="cardStyle">
                        <span v-for="n in 3" :key="n" class="h-1 rounded-full" :style="{ background: colors.muted, width: `${90 - n * 16}%` }"></span>
                    </span>
                    <span :style="{ background: `color-mix(in srgb, ${primary} 34%, #0b1020)`, borderRadius: `${radius + 2}px` }"></span>
                </div>
            </div>
        </div>
    </div>
</template>
