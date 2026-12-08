<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({ shared: { type: Array, required: true } });
const { t } = useI18n();

// The pages a shared website opens; SiteShare::ROUTES decides on the server.
const tools = [
    ['use_file_manager', 'websites.filemanager', 'users.permissions.name.use_file_manager'],
    ['manage_ssl', 'websites.ssl', 'users.permissions.name.manage_ssl'],
    ['manage_cron_jobs', 'websites.cronjobs.index', 'users.permissions.name.manage_cron_jobs'],
    ['manage_redis', 'websites.redis-cache.index', 'shares.redis'],
    ['manage_git', 'websites.git.index', 'users.permissions.name.manage_git'],
    ['use_terminal', 'websites.terminal.index', 'users.permissions.name.use_terminal'],
    ['manage_websites', 'websites.logs.index', 'shares.logsShort'],
    ['manage_websites', 'websites.edge-cache.index', 'shares.edge'],
];
</script>

<template>
    <section class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <h2 class="p-4 font-semibold">{{ t('shares.shared') }}</h2>
        <p v-if="!shared.length" class="px-4 pb-4 text-sm text-slate-500 dark:text-slate-400">{{ t('shares.sharedNone') }}</p>
        <div v-for="share in shared" :key="share.id" class="border-t border-slate-200 p-4 text-sm dark:border-slate-800">
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ t('shares.owner', { name: share.owner }) }}</p>
            <p v-if="!share.websites.length" class="mt-1">{{ t('shares.closed') }}</p>
            <div v-for="website in share.websites" :key="website.id" class="mt-3">
                <p class="break-all font-medium">{{ website.domain }}</p>
                <div class="mt-1.5 flex flex-wrap gap-2">
                    <Link
                        v-for="[permission, name, label] in tools.filter((tool) => share.permissions.includes(tool[0]))" :key="name"
                        :href="route(name, { id: website.id })"
                        class="rounded-md border border-slate-300 px-2.5 py-1 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                    >{{ t(label) }}</Link>
                </div>
            </div>
        </div>
    </section>
</template>
