<script setup>
const { appName } = window.DPanel.composables.useBranding();
</script>

<template>
    <footer class="flex flex-col items-center gap-1 border-t border-slate-200 px-4 py-5 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
        <strong class="text-slate-700 dark:text-slate-200">{{ appName }}</strong>
        <slot name="links" />
    </footer>
</template>
