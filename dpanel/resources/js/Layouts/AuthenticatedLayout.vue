<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DefaultAuthenticatedLayout from '@/Layouts/Default/AuthenticatedLayout.vue';
import ThemeBoundary from '@/theme/ThemeBoundary.vue';
import {
    dismissFallbackNotice,
    getAuthenticatedLayoutOverride,
    resolveRoleSector,
    themeRegistry,
} from '@/theme/registry';

const page = usePage();
const sector = computed(() => resolveRoleSector(page.props.auth?.roles, Boolean(page.props.auth?.user)));
const customLayout = computed(() => getAuthenticatedLayoutOverride(sector.value));
const layoutLabel = computed(() => `layouts.${sector.value}`);
const showFallbackBanner = computed(() => themeRegistry.status === 'fallback' && !themeRegistry.noticeDismissed);
</script>

<template>
    <ThemeBoundary v-if="customLayout" :label="layoutLabel">
        <component :is="customLayout" v-bind="$attrs">
            <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                <slot :name="slotName" v-bind="slotProps || {}" />
            </template>
        </component>
        <template #fallback>
            <DefaultAuthenticatedLayout v-bind="$attrs">
                <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                    <slot :name="slotName" v-bind="slotProps || {}" />
                </template>
            </DefaultAuthenticatedLayout>
        </template>
    </ThemeBoundary>

    <DefaultAuthenticatedLayout v-else v-bind="$attrs">
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </DefaultAuthenticatedLayout>

    <div
        v-if="showFallbackBanner"
        role="alert"
        class="fixed bottom-4 right-4 z-[60] flex max-w-md items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 shadow-lg dark:border-amber-700 dark:bg-amber-950/95 dark:text-amber-100"
    >
        <i class="bi bi-exclamation-triangle-fill mt-0.5 text-amber-500"></i>
        <div class="min-w-0 flex-1">
            <p class="font-semibold">Fell back to Default Theme</p>
            <p class="mt-0.5 break-words opacity-90">{{ themeRegistry.fallbackReason }}</p>
        </div>
        <button
            type="button"
            class="rounded p-1 text-amber-700 hover:bg-amber-200/60 dark:text-amber-200 dark:hover:bg-amber-900"
            aria-label="Dismiss"
            @click="dismissFallbackNotice"
        >
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
</template>
