import { computed, nextTick, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { groupMenu } from './groups';
import { useText } from './text';

/** Colours of a group: a soft tile, a solid tile, or the icon alone. */
export const TONES = {
    blue: { soft: 'bg-blue-50 text-blue-600 dark:bg-blue-500/15 dark:text-blue-300', solid: 'bg-blue-600 text-[#fff]', ink: 'text-blue-600 dark:text-blue-400' },
    amber: { soft: 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300', solid: 'bg-amber-600 text-[#fff]', ink: 'text-amber-600 dark:text-amber-400' },
    cyan: { soft: 'bg-cyan-50 text-cyan-600 dark:bg-cyan-500/15 dark:text-cyan-300', solid: 'bg-cyan-600 text-[#fff]', ink: 'text-cyan-600 dark:text-cyan-400' },
    green: { soft: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300', solid: 'bg-emerald-600 text-[#fff]', ink: 'text-emerald-600 dark:text-emerald-400' },
    violet: { soft: 'bg-violet-50 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300', solid: 'bg-violet-600 text-[#fff]', ink: 'text-violet-600 dark:text-violet-400' },
    red: { soft: 'bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-300', solid: 'bg-red-600 text-[#fff]', ink: 'text-red-600 dark:text-red-400' },
};

/**
 * The panel's pages in groups, ready for a menu or a dashboard.
 * Each group is { id, label, icon, tone, active, href, items }, each item { route, label, hint, iconClass, href, active }.
 * The first group of `menu` is the overview: the dashboard, usage, bandwidth and monitoring.
 */
export function useDesk() {
    const { t } = useI18n();
    const text = useText();
    const { visibleMenu, resolveItemRouteName, isItemActive } = window.DPanel.composables.usePanelMenu();
    const { panelRoute } = window.DPanel.composables.usePanelRoute();

    const toItem = (item) => ({
        route: item.route,
        label: item.label,
        hint: item.hint ?? '',
        iconClass: item.iconClass || 'bi bi-dot',
        href: panelRoute(item.route, item.routeParams ?? {}),
        active: isItemActive({ ...item, routeName: item.route }),
    });
    const toGroup = (group) => {
        const items = group.items.map(toItem);

        return { ...group, label: text(group.id), items, href: items[0].href, active: items.some((item) => item.active) };
    };

    const page = usePage();
    const menu = computed(() => {
        void page.url; // the active page follows the address
        const sections = groupMenu(visibleMenu.value, resolveItemRouteName);
        const overview = [{ route: 'dashboard', label: t('dashboard.title'), iconClass: 'bi bi-speedometer2' }, ...sections.flatMap((section) => section.links)];

        return [{ id: 'overview', icon: 'bi-speedometer2', tone: 'blue', items: overview }, ...sections.flatMap((section) => section.groups)].map(toGroup);
    });
    const groups = computed(() => menu.value.slice(1));
    const find = (route) => menu.value.flatMap((group) => group.items).find((item) => item.route === route);

    return { t, text, menu, groups, find, panelRoute, activeGroup: computed(() => menu.value.find((group) => group.active) ?? null) };
}

/** Groups with only the pages that have every word of `query` in their name, hint or group. */
export function filterGroups(groups, query) {
    const words = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return groups;

    return groups
        .map((group) => ({ ...group, items: group.items.filter((item) => words.every((word) => `${item.label} ${item.hint} ${group.label}`.toLowerCase().includes(word))) }))
        .filter((group) => group.items.length);
}

/** Scrolls a long menu to the current page. Every page mounts its own menu, so this runs on each visit. */
export function useActiveInView() {
    const nav = ref(null);
    onMounted(async () => {
        await nextTick();
        const active = nav.value?.querySelector('[data-sidebar-active="true"]');
        if (active) nav.value.scrollTop = active.getBoundingClientRect().top - nav.value.getBoundingClientRect().top - nav.value.clientHeight / 2;
    });

    return nav;
}
