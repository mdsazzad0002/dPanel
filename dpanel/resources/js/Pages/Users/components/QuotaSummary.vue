<script setup>
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
defineProps({
    quota: { type: Object, default: null },
    managedByBilling: { type: Boolean, default: false },
});
const noLimitAtZero = (value) => (value > 0 ? value : t('users.manage.unlimited'));
</script>

<template>
    <template v-if="quota">
        <div>{{ t('users.manage.lim.disk', { n: quota.max_storage_mb }) }}</div>
        <div>{{ t('users.manage.lim.email', { n: quota.max_mailboxes }) }}</div>
        <div>{{ t('users.manage.lim.db', { n: quota.max_databases }) }}</div>
        <div>{{ t('users.manage.lim.bandwidth', { n: noLimitAtZero(quota.max_bandwidth_gb) }) }}</div>
        <div>{{ t('users.manage.lim.websites', { n: quota.max_websites }) }}</div>
    </template>
    <span v-else>{{ t('users.manage.unlimited') }}</span>
    <span
        v-if="managedByBilling"
        :title="t('users.quota.billingHint')"
        class="mt-1 inline-block rounded-full bg-indigo-100 px-2 py-0.5 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300"
    >{{ t('users.quota.billing') }}</span>
</template>
