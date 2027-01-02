import { computed } from 'vue';
import { groupMenu } from './groups';
import { useText } from './text';

/** The grouped menu, its flat list of pages, and where the user is now. */
export function useMenu() {
    const text = useText();
    const { visibleMenu, resolveItemRouteName, isItemActive } = window.DPanel.composables.usePanelMenu();
    const { panelRoute } = window.DPanel.composables.usePanelRoute();

    const sections = computed(() => groupMenu(visibleMenu.value, resolveItemRouteName));
    const groups = computed(() => sections.value.flatMap((section) => section.groups));
    const pages = computed(() => [
        ...sections.value.flatMap((section) => section.links.map((item) => ({ ...item, group: text(section.id) }))),
        ...groups.value.flatMap((group) => group.items.map((item) => ({ ...item, group: text(group.id), groupId: group.id }))),
    ]);
    const isActive = (item) => isItemActive({ ...item, routeName: item.route });

    return {
        sections,
        groups,
        pages,
        isActive,
        has: (route) => pages.value.some((item) => item.route === route),
        page: (route) => pages.value.find((item) => item.route === route),
        current: computed(() => pages.value.find(isActive) ?? null),
        hrefOf: (item) => panelRoute(item.route, item.routeParams ?? {}),
    };
}

/** @returns {boolean} every word of the query is somewhere in the page's name, hint or group */
export const matches = (item, query) => {
    const words = query.trim().toLowerCase().split(/\s+/);
    const haystack = `${item.label} ${item.hint} ${item.group}`.toLowerCase();

    return words.every((word) => haystack.includes(word));
};
