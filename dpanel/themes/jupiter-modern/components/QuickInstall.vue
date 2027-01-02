<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import BirdScene from './BirdScene.vue';
import ToolIcon from './ToolIcon.vue';
import { useText } from '../lib/text';

// `routes`: the pages this user may open. A shortcut to any other page is left out.
const props = defineProps({ routes: { type: Set, required: true } });

const text = useText();
const { panelRoute } = window.DPanel.composables.usePanelRoute();

const apps = computed(() => [
    { name: 'WordPress', note: 'cms', icon: 'wordpress', route: 'wordpress.index' },
    { name: 'Node.js', note: 'runtime', icon: 'node', route: 'apps.node.index' },
    { name: 'Docker', note: 'templates', icon: 'docker', route: 'docker.templates' },
    { name: 'Postgres', note: 'database', icon: 'postgres', route: 'databases.postgresql' },
].filter((app) => props.routes.has(app.route)));
</script>

<template>
    <section v-if="apps.length" class="jm-card overflow-hidden">
        <BirdScene />
        <div class="p-4">
            <h2 class="text-[15px] font-semibold text-slate-900 dark:text-white">{{ text('quickTitle') }}</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ text('quickText') }}</p>
            <div class="mt-3 grid grid-cols-2 gap-2">
                <Link v-for="app in apps" :key="app.name" :href="panelRoute(app.route)" class="jm-tile jm-tile-link flex min-w-0 items-center gap-2.5 rounded-lg px-2.5 py-2">
                    <ToolIcon :name="app.icon" class="h-[22px] w-[22px] shrink-0" />
                    <span class="min-w-0 leading-tight">
                        <span class="block truncate text-[13px] font-medium text-slate-900 dark:text-slate-100">{{ app.name }}</span>
                        <span class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ text(app.note) }}</span>
                    </span>
                </Link>
            </div>
            <Link v-if="routes.has('docker.templates')" :href="panelRoute('docker.templates')" class="jm-button mt-3 flex h-9 w-full items-center justify-center gap-2 rounded-lg text-[13px] font-semibold">
                <ToolIcon name="rocket" class="h-4 w-4" />{{ text('browse') }}
            </Link>
        </div>
    </section>
</template>
