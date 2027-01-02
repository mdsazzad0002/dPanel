<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { menuColor } from '@/navigation/menuColors';
import { sectionLabel } from '@/navigation/panelMenu';

// The panel menu as a bar: one button per section, and what does not fit under "More".
const props = defineProps({
    menu: { type: Array, required: true },
    isActive: { type: Function, required: true },
    hrefOf: { type: Function, required: true },
});

const { t } = useI18n();
const page = usePage();
const barRef = ref(null);
const rulerRef = ref(null);
const fitting = ref(Infinity);
const openId = ref(null);

const isOn = (item) => props.isActive(item) || Boolean(item.children?.some((child) => props.isActive(child)));

const entries = computed(() => {
    const list = [];
    for (const item of props.menu) {
        if (!item.section) {
            list.push({ id: item.routeName ?? item.label, label: item.label, link: item, items: [], active: isOn(item) });
            continue;
        }
        let entry = list.find((candidate) => candidate.id === item.section);
        if (!entry) {
            entry = { id: item.section, label: sectionLabel(item.section), items: [], active: false };
            list.push(entry);
        }
        entry.items.push(item);
        entry.active ||= isOn(item);
    }

    return list;
});

const shown = computed(() => entries.value.slice(0, fitting.value));
const rest = computed(() => entries.value.slice(fitting.value).flatMap((entry) => (entry.link ? [entry.link] : entry.items)));
const buttons = computed(() => (rest.value.length
    ? [...shown.value, { id: 'more', label: t('layout.moreMenu'), items: rest.value, active: rest.value.some(isOn) }]
    : shown.value));
const open = computed(() => buttons.value.find((entry) => entry.id === openId.value && entry.items.length) ?? null);

// A group becomes a titled block; single pages of the section share one block.
const blocks = computed(() => {
    const items = open.value?.items ?? [];
    const singles = items.filter((item) => !item.children);

    return [
        ...(singles.length ? [{ id: 'pages', items: singles }] : []),
        ...items.filter((item) => item.children).map((group) => ({ id: group.id ?? group.label, title: group.label, parent: group, items: group.children })),
    ];
});

// The ruler holds every button plus "More", so the count does not depend on what is shown.
const measure = () => {
    const width = barRef.value?.clientWidth ?? 0;
    const widths = [...(rulerRef.value?.children ?? [])].map((element) => element.getBoundingClientRect().width);
    const more = widths.pop() ?? 0;
    if (!width || !widths.length) return;
    if (widths.reduce((sum, value) => sum + value, 0) <= width) {
        fitting.value = Infinity;
        return;
    }
    let used = more;
    fitting.value = widths.findIndex((value) => (used += value) > width);
};

const close = () => { openId.value = null; };
const toggle = (entry) => { openId.value = openId.value === entry.id ? null : entry.id; };
const onOutside = (event) => {
    if (openId.value && !barRef.value?.parentElement?.contains(event.target)) close();
};
const onEscape = (event) => {
    if (event.key !== 'Escape' || !openId.value) return;
    const button = barRef.value?.querySelector('[aria-expanded="true"]');
    close();
    button?.focus();
};

let observer = null;
onMounted(() => {
    observer = new ResizeObserver(measure);
    observer.observe(barRef.value);
    observer.observe(rulerRef.value); // web font or language change
    document.addEventListener('click', onOutside);
    document.addEventListener('keydown', onEscape);
});
onUnmounted(() => {
    observer?.disconnect();
    document.removeEventListener('click', onOutside);
    document.removeEventListener('keydown', onEscape);
});
watch(entries, () => nextTick(measure));
watch(() => page.url, close);
</script>

<template>
    <nav
        data-dp-part="topnav"
        :aria-label="t('layout.mainMenu')"
        class="sticky top-16 z-20 hidden border-b border-slate-200 bg-white px-4 dark:border-slate-800 dark:bg-slate-900 sm:px-6 md:block"
    >
        <div ref="barRef" class="flex h-12 items-center">
            <template v-for="entry in buttons" :key="entry.id">
                <Link v-if="entry.link && hrefOf(entry.link)" :href="hrefOf(entry.link)" class="shrink-0 px-0.5">
                    <span
                        :data-dp-tab="entry.active ? 'active' : ''"
                        :class="['flex h-9 items-center whitespace-nowrap rounded-lg px-3 text-sm font-medium transition-colors', entry.active ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
                    >{{ entry.label }}</span>
                </Link>
                <button v-else type="button" class="shrink-0 px-0.5" :aria-expanded="openId === entry.id" aria-controls="dp-topnav-panel" @click="toggle(entry)">
                    <span
                        :data-dp-tab="entry.active || openId === entry.id ? 'active' : ''"
                        :class="['flex h-9 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-sm font-medium transition-colors', entry.active || openId === entry.id ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
                    >{{ entry.label }}<i :class="['bi bi-chevron-down text-[10px] opacity-60 transition-transform', openId === entry.id && 'rotate-180']"></i></span>
                </button>
            </template>
        </div>

        <div class="pointer-events-none invisible absolute inset-x-0 top-0 h-0 overflow-hidden" aria-hidden="true">
            <div ref="rulerRef" class="flex w-max">
                <span v-for="entry in entries" :key="entry.id" class="shrink-0 px-0.5"><span class="flex h-9 items-center gap-1.5 whitespace-nowrap px-3 text-sm font-medium">{{ entry.label }}<i v-if="!entry.link" class="bi bi-chevron-down text-[10px]"></i></span></span>
                <span class="shrink-0 px-0.5"><span class="flex h-9 items-center gap-1.5 whitespace-nowrap px-3 text-sm font-medium">{{ t('layout.moreMenu') }}<i class="bi bi-chevron-down text-[10px]"></i></span></span>
            </div>
        </div>

        <div
            v-if="open"
            id="dp-topnav-panel"
            class="absolute inset-x-0 top-full max-h-[calc(100vh-8rem)] overflow-y-auto border-b border-slate-200 bg-white px-4 py-5 shadow-lg dark:border-slate-800 dark:bg-slate-900 sm:px-6"
        >
            <div class="gap-x-8 [columns:15rem]">
                <section v-for="block in blocks" :key="block.id" class="mb-5 break-inside-avoid">
                    <h2 v-if="block.title" class="mb-1 px-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ block.title }}</h2>
                    <Link
                        v-for="item in block.items.filter(hrefOf)"
                        :key="item.label"
                        :href="hrefOf(item)"
                        :data-sidebar-active="isActive(item) ? 'true' : null"
                        :class="['flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm transition-colors', isActive(item) ? 'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800']"
                        @click="close"
                    >
                        <span data-dp-icon :class="['inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg', menuColor(block.parent ?? item).bg, menuColor(block.parent ?? item).text]">
                            <i :class="['text-[15px]', item.iconClass || 'bi bi-grid']"></i>
                        </span>
                        <span class="min-w-0 truncate">{{ item.label }}</span>
                    </Link>
                </section>
            </div>
        </div>
    </nav>
</template>
