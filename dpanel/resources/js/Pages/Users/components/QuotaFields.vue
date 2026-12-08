<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { defaultQuota } from './quota';
import QuotaSummary from './QuotaSummary.vue';

const { t } = useI18n();
// The limits of one account, in `form.quota`; null means no limits.
const props = defineProps({
    form: { type: Object, required: true },
    managedByBilling: { type: Boolean, default: false },
    currentQuota: { type: Object, default: null },
});

// A customer always has limits; an admin or reseller may have none.
const required = computed(() => props.form.role === 'general');
const limited = computed({
    get: () => props.form.quota !== null,
    set: (on) => { props.form.quota = on ? { ...(props.currentQuota ?? defaultQuota()) } : null; },
});

const numberGroups = [
    { help: null, fields: [['max_storage_mb', 'storage', 1, 1048576], ['max_mailboxes', 'mailboxes', 1, 99999], ['max_websites', 'websites', 0, 99999], ['max_databases', 'databases', 0, 99999], ['max_bandwidth_gb', 'bandwidth', 0, 1048576]] },
    { help: 'mailHelp', fields: [['max_emails_per_hour', 'emailsHour', 0, 1000000], ['max_emails_per_day', 'emailsDay', 0, 10000000]] },
    { help: 'phpHelp', fields: [['max_cpu_percent', 'cpu', 0, 6400], ['max_memory_mb', 'memory', 0, 1048576], ['max_processes', 'processes', 0, 100000]] },
];
const selects = [
    { key: 'enforcement_mode', label: 'disk', help: 'diskHelp', options: ['report', 'enforce'] },
    { key: 'over_bandwidth_action', label: 'overBandwidth', help: 'bandwidthHelp', options: ['notify', 'block'] },
];
const error = (key) => props.form.errors[`quota.${key}`];
const inputClass = 'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
</script>

<template>
    <section class="space-y-4 rounded-lg border border-slate-200 p-4 dark:border-slate-800">
        <h3 class="text-sm font-semibold">{{ t('users.quota.title') }}</h3>

        <div v-if="managedByBilling" class="space-y-2 text-sm">
            <p class="text-slate-500 dark:text-slate-400">{{ t('users.quota.billingHint') }}</p>
            <QuotaSummary :quota="currentQuota" />
        </div>

        <template v-else>
            <label v-if="!required" class="flex items-center gap-2 text-sm">
                <input v-model="limited" type="checkbox" class="rounded border-slate-300" />
                {{ t('users.quota.limit') }}
            </label>

            <template v-if="form.quota">
                <div v-for="(group, index) in numberGroups" :key="index">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div v-for="[key, label, min, max] in group.fields" :key="key">
                            <label :for="`quota-${key}`" class="mb-1 block text-sm">{{ t(`users.quota.${label}`) }}</label>
                            <input :id="`quota-${key}`" v-model.number="form.quota[key]" type="number" required :min="min" :max="max" :class="inputClass" />
                            <p v-if="error(key)" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ error(key) }}</p>
                        </div>
                    </div>
                    <p v-if="group.help" class="mt-2 text-xs text-slate-500">{{ t(`users.quota.${group.help}`) }}</p>
                </div>

                <div v-for="item in selects" :key="item.key">
                    <label :for="`quota-${item.key}`" class="mb-1 block text-sm">{{ t(`users.quota.${item.label}`) }}</label>
                    <select :id="`quota-${item.key}`" v-model="form.quota[item.key]" :class="inputClass">
                        <option v-for="option in item.options" :key="option" :value="option">{{ t(`users.quota.${option}`) }}</option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500">{{ t(`users.quota.${item.help}`) }}</p>
                    <p v-if="error(item.key)" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ error(item.key) }}</p>
                </div>

                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="form.quota.allow_forwarding" type="checkbox" class="rounded border-slate-300" /> {{ t('users.quota.forwarding') }}</label>
                    <label class="flex items-center gap-2"><input v-model="form.quota.allow_aliases" type="checkbox" class="rounded border-slate-300" /> {{ t('users.quota.aliases') }}</label>
                </div>
            </template>
        </template>

        <p v-if="form.errors.quota" class="text-xs text-red-600 dark:text-red-400">{{ form.errors.quota }}</p>
    </section>
</template>
