<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useDesk } from '@kit/desk';

const { activeGroup } = useDesk();
const tabs = ref(null);
onMounted(async () => {
    await nextTick();
    const active = tabs.value?.querySelector('[aria-current="page"]');
    if (active) tabs.value.scrollLeft = active.offsetLeft - tabs.value.clientWidth / 2;
});
</script>

<template>
    <div class="sticky top-0 z-30">
        <header data-dp-part="topbar" class="flex h-14 items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 dark:border-slate-800 dark:bg-slate-900 sm:gap-4 sm:px-6">
            <slot name="toggle" />
            <slot name="search" />
            <slot name="actions" />
        </header>
        <!-- The pages of the group you are in -->
        <nav v-if="activeGroup" ref="tabs" :aria-label="activeGroup.label" class="relative flex overflow-x-auto border-b border-slate-200 bg-white px-2 dark:border-slate-800 dark:bg-slate-900 sm:px-4 [scrollbar-width:none]">
            <Link
                v-for="item in activeGroup.items"
                :key="item.route"
                :href="item.href"
                :aria-current="item.active ? 'page' : null"
                :class="['shrink-0 whitespace-nowrap border-b-2 px-3 py-2.5 text-[13px]', item.active ? 'border-blue-600 font-semibold text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white']"
            >{{ item.label }}</Link>
        </nav>
    </div>
</template>
