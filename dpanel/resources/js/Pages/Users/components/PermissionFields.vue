<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
// What one user may do, in `form.permissions`. An admin always has everything.
const props = defineProps({
    form: { type: Object, required: true },
    /** What the signed-in admin or reseller may give to this role. */
    grantable: { type: Array, default: () => [] },
    defaults: { type: Array, default: () => [] },
    /** What the user had when the form opened. */
    current: { type: Array, default: () => [] },
    /** The most their billing plan allows; null without one. */
    planPermissions: { type: Array, default: null },
});

const groups = [
    ['websites', ['manage_websites', 'use_file_manager', 'manage_ssl', 'manage_cron_jobs', 'manage_redis', 'manage_git', 'use_terminal']],
    ['services', ['manage_dns', 'manage_email', 'manage_mail_dns', 'view_mail_health', 'manage_databases', 'manage_backups']],
    ['reseller', ['manage_users', 'manage_php', 'manage_migrations', 'view_monitoring']],
    ['server', ['manage_security', 'manage_servers', 'view_security_center', 'manage_mail_server']],
];

const isAdmin = computed(() => props.form.role === 'admin');
const offered = computed(() => {
    if (props.planPermissions === null) return new Set([...props.grantable, ...props.form.permissions]);
    return new Set(props.planPermissions.filter((name) => props.grantable.includes(name) || props.current.includes(name)));
});
const shownGroups = computed(() => groups
    .map(([key, names]) => ({ key, names: names.filter((name) => offered.value.has(name)) }))
    .filter((group) => group.names.length));
const allOn = computed(() => [...offered.value].every((name) => props.form.permissions.includes(name)));
const toggleAll = () => { props.form.permissions = allOn.value ? [] : [...offered.value]; };
const error = computed(() => props.form.errors.permissions
    ?? Object.entries(props.form.errors).find(([key]) => key.startsWith('permissions.'))?.[1]);
</script>

<template>
    <section class="space-y-4 rounded-lg border border-slate-200 p-4 dark:border-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold">{{ t('users.permissions.title') }}</h3>
            <div v-if="!isAdmin" class="flex gap-3 text-xs">
                <button type="button" class="text-blue-600 hover:underline dark:text-blue-400" @click="toggleAll">
                    {{ allOn ? t('users.permissions.none') : t('users.permissions.all') }}
                </button>
                <button v-if="planPermissions === null" type="button" class="text-blue-600 hover:underline dark:text-blue-400" @click="form.permissions = [...defaults]">
                    {{ t('users.permissions.defaults') }}
                </button>
            </div>
        </div>

        <p v-if="isAdmin" class="text-sm text-slate-500 dark:text-slate-400">{{ t('users.permissions.admin') }}</p>
        <template v-else>
            <p v-if="planPermissions !== null" class="text-sm text-slate-500 dark:text-slate-400">{{ t('users.permissions.plan') }}</p>
            <fieldset v-for="group in shownGroups" :key="group.key">
                <legend class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ t(`users.permissions.group.${group.key}`) }}</legend>
                <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2">
                    <label v-for="name in group.names" :key="name" class="flex items-start gap-2 text-sm">
                        <input v-model="form.permissions" type="checkbox" :value="name" class="mt-0.5 rounded border-slate-300 dark:border-slate-700" />
                        {{ t(`users.permissions.name.${name}`) }}
                    </label>
                </div>
            </fieldset>
        </template>

        <p v-if="error" class="text-xs text-red-600 dark:text-red-400">{{ error }}</p>
    </section>
</template>
