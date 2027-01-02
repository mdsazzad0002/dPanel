<script setup>
import { ref } from 'vue';
import { useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import JumpBox from '../components/JumpBox.vue';
import Sidebar from '../components/Sidebar.vue';
import Topbar from '../components/Topbar.vue';

const { t } = useI18n();
const { ImpersonationBanner } = window.DPanel.components;

const menuOpen = ref(false);
const collapsed = useRemember(false, 'md.sidebar.collapsed');
const jump = ref(null);
</script>

<template>
    <div class="md-page min-h-screen overflow-x-clip text-slate-900 dark:text-slate-100">
        <div v-if="menuOpen" class="fixed inset-0 z-40 bg-black/60 md:hidden" @click="menuOpen = false"></div>
        <Sidebar :open="menuOpen" :collapsed="collapsed" @close="menuOpen = false" @expand="collapsed = false" />

        <div :class="['flex min-h-screen flex-col transition-[padding] duration-200', collapsed ? 'md:pl-[76px]' : 'md:pl-[264px]']">
            <Topbar @open-menu="menuOpen = true" @toggle="collapsed = !collapsed" @search="jump?.open()" />

            <!-- Every page of the panel renders here -->
            <main class="min-w-0 flex-1 px-3.5 py-6 sm:px-7 sm:py-8">
                <ImpersonationBanner />
                <div v-if="$slots.header" class="mb-5"><slot name="header" /></div>
                <slot />
            </main>

            <footer class="flex flex-wrap items-center justify-end gap-x-4 gap-y-1 px-7 py-5 text-xs text-slate-500 dark:text-slate-400">
                <a href="/privacy-policy" target="_blank" class="hover:text-slate-900 dark:hover:text-white">{{ t('layout.privacyPolicy') }}</a>
                <a href="/terms-and-conditions" target="_blank" class="hover:text-slate-900 dark:hover:text-white">{{ t('layout.terms') }}</a>
            </footer>
        </div>

        <JumpBox ref="jump" />
    </div>
</template>
