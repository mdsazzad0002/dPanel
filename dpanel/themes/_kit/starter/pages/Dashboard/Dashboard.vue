<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { t } = useI18n();
const { usePanelMenu, usePanelRoute, usePanelAuth } = window.DPanel.composables;
const { visibleMenu, sectionLabel, resolveItemRouteName } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const { user } = usePanelAuth();

const filter = ref('');

// Group visible menu items by section into a cPanel-style icon grid.
const sections = computed(() => {
    const query = filter.value.trim().toLowerCase();
    const map = new Map();

    for (const item of visibleMenu.value) {
        const key = item.section || 'General';
        const links = item.children?.length
            ? item.children.map((child) => ({
                label: child.label,
                hint: child.hint,
                iconClass: child.iconClass || item.iconClass || 'bi bi-grid',
                routeName: child.routeName,
                routeParams: child.routeParams || {},
            }))
            : (resolveItemRouteName(item) ? [{
                label: item.label,
                hint: item.hint,
                iconClass: item.iconClass || 'bi bi-grid',
                routeName: resolveItemRouteName(item),
                routeParams: item.routeParams || {},
            }] : []);

        const matched = links.filter((link) => {
            if (!link.routeName || link.routeName === 'dashboard') return false;
            if (!query) return true;
            return `${link.label} ${link.hint || ''}`.toLowerCase().includes(query);
        });

        if (!matched.length) continue;
        if (!map.has(key)) map.set(key, []);
        map.get(key).push(...matched);
    }

    return Array.from(map.entries()).map(([section, items]) => ({
        section,
        title: sectionLabel(section),
        items,
    }));
});
</script>

<template>
    <Head :title="t('layout.dashboard')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">
                        {{ t('layout.dashboard') }}
                    </h1>
                    <p v-if="user?.name" class="text-sm text-slate-500 dark:text-slate-400">
                        {{ user.name }}
                    </p>
                </div>
                <input
                    v-model="filter"
                    type="search"
                    :placeholder="t('layout.searchPlaceholder')"
                    class="w-full max-w-xs rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                />
            </div>
        </template>

        <div class="space-y-6">
            <section
                v-for="group in sections"
                :key="group.section"
                class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900/60"
            >
                <h2 class="mb-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    {{ group.title }}
                </h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    <Link
                        v-for="item in group.items"
                        :key="`${group.section}-${item.routeName}-${item.label}`"
                        :href="panelRoute(item.routeName, item.routeParams)"
                        class="flex items-center gap-3 rounded-xl border border-slate-200/70 bg-slate-50/70 p-3.5 transition-all hover:border-indigo-400 hover:bg-indigo-50/50 dark:border-slate-800 dark:bg-slate-950/40 dark:hover:border-indigo-500/60 dark:hover:bg-indigo-950/30"
                    >
                        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-300">
                            <i :class="['text-lg', item.iconClass]"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ item.label }}</span>
                            <span v-if="item.hint" class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                        </span>
                    </Link>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
