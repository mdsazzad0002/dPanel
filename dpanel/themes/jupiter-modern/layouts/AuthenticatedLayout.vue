<script setup>
import { ref } from 'vue';
import { useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import SearchBox from '../components/SearchBox.vue';
import Sidebar from '../components/Sidebar.vue';
import Topbar from '../components/Topbar.vue';

const { t } = useI18n();
const { ImpersonationBanner } = window.DPanel.components;
const { appName, appVersion } = window.DPanel.composables.useBranding();

const menuOpen = ref(false);
const collapsed = useRemember(false, 'jm.sidebar.collapsed');
const search = ref(null);
</script>

<template>
    <div class="jm-page min-h-screen overflow-x-clip text-slate-900 dark:text-slate-100">
        <div v-if="menuOpen" class="fixed inset-0 z-40 bg-black/50 md:hidden" @click="menuOpen = false"></div>
        <Sidebar :open="menuOpen" :collapsed="collapsed" @close="menuOpen = false" @toggle="collapsed = !collapsed" />

        <div :class="['flex min-h-screen flex-col transition-[padding] duration-200', collapsed ? 'md:pl-[72px]' : 'md:pl-60']">
            <Topbar @open-menu="menuOpen = true" @search="search?.open()" />

            <!-- Every page of the panel renders here -->
            <main class="min-w-0 flex-1 px-3.5 py-5 sm:px-6">
                <ImpersonationBanner />
                <div v-if="$slots.header" class="mb-5"><slot name="header" /></div>
                <slot />
            </main>

            <footer class="px-6 py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                <p class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
                    <a href="/privacy-policy" target="_blank" class="hover:text-slate-900 dark:hover:text-white">{{ t('layout.privacyPolicy') }}</a>
                    <a href="/terms-and-conditions" target="_blank" class="hover:text-slate-900 dark:hover:text-white">{{ t('layout.terms') }}</a>
                </p>
                <p class="mt-1.5">{{ appName }} v{{ appVersion }} · {{ t('layout.footerTagline') }}</p>
            </footer>
        </div>

        <SearchBox ref="search" />
    </div>
</template>
