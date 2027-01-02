<script setup>
const { usePanelShell, useBranding } = window.DPanel.composables;
const { collapsed } = usePanelShell();
const { appName } = useBranding();
</script>

<!-- The "dark" class keeps this sidebar dark in light mode too. Remove it to follow the panel. -->
<template>
    <div class="dark flex min-h-0 flex-1 flex-col bg-slate-900">
        <div class="flex h-16 shrink-0 items-center gap-2.5 px-5 font-semibold text-white" :class="collapsed ? 'justify-center' : ''">
            <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-indigo-400"></span>
            <span v-if="!collapsed" class="truncate">{{ appName }}</span>
        </div>

        <slot name="menu" />
        <slot name="footer" />
    </div>
</template>
