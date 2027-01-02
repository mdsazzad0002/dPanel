<script setup>
defineProps({ menu: { type: Array, required: true } });
defineEmits(['pick']);
</script>

<!-- The collapsed menu: one icon per group. -->
<template>
    <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto px-4 py-3 scrollbar-thin">
        <button
            v-for="group in menu"
            :key="group.id"
            type="button"
            :title="group.label"
            :aria-label="group.label"
            :data-sidebar-active="group.active ? 'true' : null"
            :class="['flex h-10 w-full items-center justify-center rounded-lg transition-colors', group.active ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
            @click="$emit('pick', group)"
        ><i :class="['bi text-lg', group.icon]"></i></button>
    </nav>
</template>
