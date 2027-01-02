<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useDesk } from '@kit/desk';

// Icons with their names; a click opens the pages of the group next to them.
const { menu, t, panelRoute } = useDesk();
const { ApplicationLogo } = window.DPanel.components;
const { useBranding, usePanelShell } = window.DPanel.composables;
const { appVersion } = useBranding();
const { collapsed, closeSidebar } = usePanelShell();

const root = ref(null);
const openId = ref(null);
// The drawer of a phone has room for both, so there a group is always open.
const phone = window.matchMedia('(max-width: 767.98px)');
const onPhone = ref(phone.matches);
const onWidth = (event) => { onPhone.value = event.matches; };
const open = computed(() => menu.value.find((group) => group.id === openId.value)
    ?? (onPhone.value ? menu.value.find((group) => group.active) ?? menu.value[0] : null));
const close = () => { openId.value = null; };
const onPointer = (event) => { if (!onPhone.value && !root.value?.contains(event.target)) close(); };
const onKey = (event) => { if (event.key === 'Escape') close(); };
onMounted(() => {
    phone.addEventListener('change', onWidth);
    document.addEventListener('pointerdown', onPointer);
    document.addEventListener('keydown', onKey);
});
onUnmounted(() => {
    phone.removeEventListener('change', onWidth);
    document.removeEventListener('pointerdown', onPointer);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <div ref="root" class="relative flex min-h-0 flex-1">
        <div class="flex w-24 shrink-0 flex-col md:w-full">
            <Link :href="panelRoute('dashboard')" class="flex h-16 shrink-0 items-center justify-center"><ApplicationLogo size-class="w-[40px]" src="/sm_logo.png" /></Link>
            <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto px-2 pb-3 scrollbar-thin" :aria-label="t('layout.mainMenu')">
                <button
                    v-for="group in menu"
                    :key="group.id"
                    type="button"
                    :title="group.label"
                    :aria-label="group.label"
                    :aria-expanded="open?.id === group.id"
                    :data-sidebar-active="group.active ? 'true' : null"
                    :class="['flex w-full flex-col items-center gap-1 rounded-lg px-1 py-2 transition-colors', group.active ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : open?.id === group.id ? 'bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
                    @click="openId = openId === group.id && !onPhone ? null : group.id"
                >
                    <i :class="['bi text-xl leading-none', group.icon]"></i>
                    <span v-if="!collapsed" class="line-clamp-2 text-center text-[11px] font-medium leading-tight">{{ group.label }}</span>
                </button>
            </nav>
            <p class="shrink-0 pb-3 text-center text-[10px] text-slate-500 dark:text-slate-400">v{{ appVersion }}</p>
        </div>

        <div v-if="open" class="absolute inset-y-0 left-24 right-0 flex flex-col border-l border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900 md:left-full md:right-auto md:w-64 md:border-r md:shadow-2xl">
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 px-4">
                <h2 class="truncate font-bold text-slate-900 dark:text-white">{{ open.label }}</h2>
                <button type="button" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800" :aria-label="t('common.close')" @click="close(); closeSidebar()"><i class="bi bi-x-lg text-sm"></i></button>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto px-2 pb-4 scrollbar-thin">
                <Link
                    v-for="item in open.items"
                    :key="item.route"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : null"
                    @click="close"
                    :class="['block rounded-lg px-3 py-2 text-sm', item.active ? 'bg-blue-50 font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
                >{{ item.label }}</Link>
            </div>
        </div>
    </div>
</template>
