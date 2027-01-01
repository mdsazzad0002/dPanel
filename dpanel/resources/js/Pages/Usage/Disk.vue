<script setup>
// What the disk use of one account, or of one website, is made of: a card per system user, opened folder by folder.
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { usePanelApi } from '@/composables/usePanelApi';
import DiskFolder from './components/DiskFolder.vue';
import UsageMeter from './components/UsageMeter.vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const { panelRoute } = usePanelApi(t);

const props = defineProps({
    account: { type: Object, default: null },
    disk: { type: Object, default: null }, // the account's total against its quota
    website: { type: Object, default: null }, // set instead of the account when opened from a Manage page
    owners: { type: Array, default: () => [] },
});

const folderUrl = (owner) => (props.website
    ? panelRoute('websites.storage.folder', { id: props.website.id })
    : panelRoute('usage.disk.folder', { id: props.account.id, owner: owner.name }));
</script>

<template>
    <Head :title="t('usage.disk.title')" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-lg font-semibold text-slate-900 dark:text-white">{{ t('usage.disk.title') }}</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ website ? website.domain : `${account.name} · ${account.email}` }}</p>
                </div>
                <Link :href="website ? panelRoute('websites.manage', { id: website.id }) : panelRoute('usage.index')" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700">
                    <i class="bi bi-arrow-left mr-1"></i> {{ website ? t('usage.disk.backToSite') : t('usage.disk.back') }}
                </Link>
            </div>
        </template>

        <div class="space-y-4">
            <div v-if="disk" class="max-w-md rounded-xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-slate-900">
                <p class="mb-1 text-xs uppercase tracking-wide text-slate-500">{{ t('usage.cols.disk') }}</p>
                <UsageMeter :resource="disk" />
            </div>

            <DiskFolder v-for="(owner, index) in owners" :key="owner.name" :url="folderUrl(owner)" :owner="owner" :start-open="index === 0" />
            <p v-if="owners.length === 0" class="rounded-xl border border-slate-200 bg-white p-10 text-center text-slate-500 dark:border-white/10 dark:bg-slate-900">
                {{ t('usage.disk.noWebsites') }}
            </p>

            <p class="text-xs text-slate-500">{{ website ? t('usage.disk.siteFootnote') : t('usage.disk.footnote') }}</p>
        </div>
    </AuthenticatedLayout>
</template>
