<script setup>
defineProps({ percent: { type: Number, default: 0 }, thickness: { type: Number, default: 3 } });
</script>

<!-- A full turn is 100 units long, so the percentage is the dash length. -->
<template>
    <span class="relative inline-flex items-center justify-center">
        <svg viewBox="0 0 36 36" class="h-full w-full -rotate-90" aria-hidden="true">
            <circle cx="18" cy="18" r="15.915" fill="none" :stroke-width="thickness" class="stroke-slate-200 dark:stroke-slate-700" />
            <circle v-if="percent" cx="18" cy="18" r="15.915" fill="none" :stroke-width="thickness" :stroke-dasharray="`${percent} 100`" stroke-linecap="round" :class="percent >= 90 ? 'stroke-red-500' : percent >= 75 ? 'stroke-amber-500' : 'stroke-blue-600 dark:stroke-blue-500'" />
        </svg>
        <span class="absolute inset-0 flex flex-col items-center justify-center"><slot>{{ percent }}%</slot></span>
    </span>
</template>
