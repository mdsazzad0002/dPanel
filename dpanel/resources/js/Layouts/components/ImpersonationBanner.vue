<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { usePanelAuth, usePanelRoute } from '@/theme/composables';

const { t } = useI18n();
const { user, impersonation } = usePanelAuth();
const { panelRoute } = usePanelRoute();
const userName = computed(() => String(user.value?.name ?? t('layout.user')));
</script>

<template>
    <div
        v-if="impersonation?.active"
        class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-300 bg-indigo-50 px-4 py-3 text-sm text-indigo-900 dark:border-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200"
    >
        <span>
            <i class="bi bi-person-bounding-box mr-2"></i>
            <i18n-t keypath="layout.viewingAs" tag="span" scope="global">
                <template #name><strong>{{ userName }}</strong></template>
                <template #admin>{{ impersonation.admin_name }}</template>
            </i18n-t>
        </span>
        <Link
            :href="panelRoute('impersonation.stop')"
            method="post"
            as="button"
            class="rounded-md bg-indigo-600 px-3 py-2 font-medium text-white hover:bg-indigo-700"
        >
            {{ t('layout.backToAdmin') }}
        </Link>
    </div>
</template>
