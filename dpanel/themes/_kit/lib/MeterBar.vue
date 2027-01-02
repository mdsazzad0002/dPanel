<script setup>
defineProps({ percent: { type: Number, default: 0 } });
</script>

<template>
    <span class="block h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
        <span :class="['block h-full rounded-full transition-[width] duration-500', percent >= 90 ? 'bg-red-500' : percent >= 75 ? 'bg-amber-500' : 'bg-blue-600 dark:bg-blue-500']" :style="{ width: `${percent ? Math.max(percent, 2) : 0}%` }"></span>
    </span>
</template>
