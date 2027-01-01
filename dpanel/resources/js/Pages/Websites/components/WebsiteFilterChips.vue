<script setup>
defineProps({
    // [{ key, label, count }]
    chips: { type: Array, required: true },
});

const active = defineModel({ type: String, required: true });
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <button
            v-for="chip in chips"
            :key="chip.key"
            type="button"
            :aria-pressed="active === chip.key"
            class="rounded-lg border px-3 py-1.5 text-sm font-medium transition"
            :class="active === chip.key
                ? 'border-[color:var(--brand-color,#f97316)] bg-[color-mix(in_srgb,var(--brand-color,#f97316)_15%,transparent)] text-slate-900 dark:text-white'
                : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400 dark:hover:text-slate-200'"
            @click="active = chip.key"
        >
            {{ chip.label }} <span class="text-xs opacity-60">{{ chip.count }}</span>
        </button>
    </div>
</template>
