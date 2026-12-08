<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import SharedWithMe from './components/SharedWithMe.vue';
import ShareForm from './components/ShareForm.vue';

const props = defineProps({
    /** Not for somebody who only helps others. */
    canShare: { type: Boolean, default: false },
    systems: { type: Array, default: () => [] },
    permissions: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    shared: { type: Array, default: () => [] },
});
const { t } = useI18n();
const page = usePage();

/** 'new' or the ID of a share. */
const open = ref(null);
const domainsOf = (share) => props.systems.filter((item) => share.systems.includes(item.key)).map((item) => item.domains[0]).join(', ') || '-';
const remove = (share) => {
    if (window.confirm(t('shares.confirm', { email: share.email }))) {
        router.delete(route('shares.destroy', { share: share.id }), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="t('shares.title')" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-lg font-semibold">{{ t('shares.title') }}</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ t('shares.subtitle') }}</p>
            </div>
        </template>

        <div class="space-y-6">
            <div v-if="page.props.flash?.success" class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ page.props.flash.success }}</div>

            <section v-if="canShare" class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                    <h2 class="font-semibold">{{ t('shares.people') }}</h2>
                    <button v-if="systems.length && open !== 'new'" type="button" class="rounded-md bg-blue-600 px-3 py-2 text-sm text-white hover:bg-blue-700" @click="open = 'new'">{{ t('shares.add') }}</button>
                </div>
                <ShareForm v-if="open === 'new'" :systems="systems" :permissions="permissions" @done="open = null" />
                <p v-if="!people.length && open !== 'new'" class="px-4 pb-4 text-sm text-slate-500 dark:text-slate-400">{{ systems.length ? t('shares.none') : t('shares.noSites') }}</p>
                <div v-for="share in people" :key="share.id" class="border-t border-slate-200 dark:border-slate-800">
                    <div class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                        <div class="min-w-0 break-words">
                            <p class="font-medium">{{ share.name }} <span class="font-normal text-slate-500 dark:text-slate-400">{{ share.email }}</span></p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ domainsOf(share) }}</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="rounded-md border border-slate-300 px-2.5 py-1 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" @click="open = open === share.id ? null : share.id">{{ t('shares.edit') }}</button>
                            <button type="button" class="rounded-md border border-red-300 px-2.5 py-1 text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950/30" @click="remove(share)">{{ t('shares.remove') }}</button>
                        </div>
                    </div>
                    <ShareForm v-if="open === share.id" :systems="systems" :permissions="permissions" :share="share" @done="open = null" />
                </div>
            </section>

            <SharedWithMe :shared="shared" />
        </div>
    </AuthenticatedLayout>
</template>
