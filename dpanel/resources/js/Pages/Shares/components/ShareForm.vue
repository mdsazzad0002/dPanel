<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    systems: { type: Array, required: true },
    permissions: { type: Array, required: true },
    /** The person whose access changes; null for somebody new. */
    share: { type: Object, default: null },
});
const emit = defineEmits(['done']);
const { t } = useI18n();

const form = useForm({
    email: '', name: '', password: '', password_confirmation: '',
    systems: (props.share?.systems ?? []).filter((key) => props.systems.some((item) => item.key === key)),
    permissions: (props.share?.permissions ?? []).filter((name) => props.permissions.includes(name)),
});
const errorOf = (key) => form.errors[key] ?? Object.entries(form.errors).find(([name]) => name.startsWith(`${key}.`))?.[1];
const fields = computed(() => (props.share ? [] : [
    { key: 'email', type: 'email', required: true, hint: t('shares.emailHint') },
    { key: 'name', type: 'text' },
    { key: 'password', type: 'password' },
    { key: 'password_confirmation', type: 'password', label: t('shares.passwordConfirm') },
]));
const label = (name) => (name === 'manage_websites' ? t('shares.logs') : t(`users.permissions.name.${name}`));

const submit = () => {
    const options = { preserveScroll: true, onSuccess: () => emit('done') };
    if (props.share) form.patch(route('shares.update', { share: props.share.id }), options);
    else form.post(route('shares.store'), options);
};
</script>

<template>
    <form class="space-y-4 border-t border-slate-200 p-4 dark:border-slate-800" @submit.prevent="submit">
        <div v-if="fields.length" class="grid gap-3 md:grid-cols-2">
            <div v-for="field in fields" :key="field.key">
                <label :for="`share-${field.key}`" class="mb-1 block text-sm font-medium">{{ field.label ?? t(`shares.${field.key}`) }}</label>
                <input
                    :id="`share-${field.key}`" v-model="form[field.key]" :type="field.type" :required="field.required" autocomplete="new-password" maxlength="255"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                />
                <p v-if="field.hint" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ field.hint }}</p>
                <p v-if="form.errors[field.key]" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors[field.key] }}</p>
            </div>
        </div>

        <fieldset>
            <legend class="mb-1 text-sm font-medium">{{ t('shares.sites') }}</legend>
            <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">{{ t('shares.sitesHint') }}</p>
            <label v-for="item in systems" :key="item.key" class="flex items-start gap-2 py-0.5 text-sm">
                <input v-model="form.systems" type="checkbox" :value="item.key" class="mt-0.5 rounded border-slate-300 dark:border-slate-700" />
                <span class="break-all">{{ item.domains.join(', ') }}</span>
            </label>
            <p v-if="errorOf('systems')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ errorOf('systems') }}</p>
        </fieldset>

        <fieldset>
            <legend class="mb-1 text-sm font-medium">{{ t('shares.allowed') }}</legend>
            <div class="grid gap-x-4 sm:grid-cols-2">
                <label v-for="name in permissions" :key="name" class="flex items-start gap-2 py-0.5 text-sm">
                    <input v-model="form.permissions" type="checkbox" :value="name" class="mt-0.5 rounded border-slate-300 dark:border-slate-700" />
                    {{ label(name) }}
                </label>
            </div>
            <p v-if="errorOf('permissions')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ errorOf('permissions') }}</p>
        </fieldset>

        <div class="flex gap-2">
            <button type="submit" :disabled="form.processing" class="rounded-md bg-blue-600 px-3 py-2 text-sm text-white hover:bg-blue-700 disabled:opacity-50">{{ t('shares.save') }}</button>
            <button type="button" class="rounded-md border border-slate-300 px-3 py-2 text-sm hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" @click="emit('done')">{{ t('shares.cancel') }}</button>
        </div>
    </form>
</template>
