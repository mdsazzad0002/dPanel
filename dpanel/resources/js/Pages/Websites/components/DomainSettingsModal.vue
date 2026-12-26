<script setup>
import { useI18n } from 'vue-i18n';
import { computed, inject, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePanelApi } from '@/Pages/Websites/composables/usePanelApi';

const { t } = useI18n();

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    website: { type: Object, required: true },
    rootInspection: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['update:modelValue']);

const pushToast = inject('pushToast');
const { panelRoute, requestJson } = usePanelApi();

const domainInput = ref('');
const rootPathInput = ref('');
const includeSubdomains = ref(true);
const rewriteUrls = ref(true);
const ownAccount = ref(false);
const saving = ref(false);
const errorMessage = ref('');
// From the server: "migrate" = can move to an account of its own (folder moved, not copied).
const mode = ref('rename');
const target = ref(null);
const refusal = ref('');

const close = () => emit('update:modelValue', false);

const type = computed(() => String(props.website?.type || 'primary').toLowerCase());
const isAlias = computed(() => ['alias', 'alis'].includes(type.value));
const isPrimary = computed(() => type.value === 'primary');
const isWordpress = computed(() => String(props.rootInspection?.detected_app || '').toLowerCase() === 'wordpress');
const home = computed(() => String(props.website?.project_root || '').replace(/\/+$/, ''));

const oldDomain = computed(() => String(props.website?.domain || '').toLowerCase());
const newDomain = computed(() => String(domainInput.value || '').trim().toLowerCase());
const domainChanged = computed(() => newDomain.value !== '' && newDomain.value !== oldDomain.value);
// The site's own account: always on a domain change, otherwise when ticked.
const migrating = computed(() => mode.value === 'migrate' && Boolean(target.value) && (domainChanged.value || ownAccount.value));
const canOwnAccount = computed(() => mode.value === 'migrate' && Boolean(target.value) && !domainChanged.value);
const rootChanged = computed(() => {
    const value = String(rootPathInput.value || '').trim().replace(/\/+$/, '');
    return value !== '' && value !== String(props.website?.root_path || '').replace(/\/+$/, '');
});

watch(() => props.modelValue, (isOpen) => {
    if (!isOpen) return;
    domainInput.value = String(props.website?.domain || '');
    rootPathInput.value = String(props.website?.root_path || '');
    includeSubdomains.value = true;
    rewriteUrls.value = true;
    ownAccount.value = false;
    errorMessage.value = '';
    target.value = null;
    refusal.value = '';
    loadPreview('');
});

let previewTimer = null;
let previewSeq = 0;
async function loadPreview(domain) {
    const seq = ++previewSeq;
    try {
        const url = panelRoute('websites.domain.show', { id: props.website.id }) + (domain ? `?domain=${encodeURIComponent(domain)}` : '');
        const data = await requestJson(url, { method: 'GET' });
        if (seq !== previewSeq) return;
        mode.value = data.mode === 'migrate' ? 'migrate' : 'rename';
        target.value = data.target || null;
        refusal.value = data.refusal || '';
    } catch {
        // The save answers with the same checks.
    }
}
watch(newDomain, (domain) => {
    if (!props.modelValue) return;
    clearTimeout(previewTimer);
    target.value = null;
    refusal.value = '';
    previewTimer = setTimeout(() => loadPreview(domain === oldDomain.value ? '' : domain), 350);
});

watch(rootPathInput, (value) => {
    if (canOwnAccount.value && String(value || '').trim().replace(/\/+$/, '') === target.value.root_path) {
        ownAccount.value = true;
    }
});

const save = async () => {
    if (saving.value) return;
    if (!domainChanged.value && !rootChanged.value && !migrating.value) {
        close();
        return;
    }
    const question = migrating.value
        ? t('websites.domainEdit.confirmMove', { domain: newDomain.value, folder: target.value?.root_path || '' })
        : t('websites.domainEdit.confirm', { from: oldDomain.value, to: newDomain.value });
    if ((domainChanged.value || migrating.value) && !window.confirm(question)) {
        return;
    }

    saving.value = true;
    errorMessage.value = '';
    try {
        const data = await requestJson(panelRoute('websites.domain.update', { id: props.website.id }), {
            method: 'PATCH',
            body: {
                domain: newDomain.value,
                ...(isAlias.value || migrating.value ? {} : { root_path: String(rootPathInput.value || '').trim() }),
                own_account: migrating.value,
                include_subdomains: includeSubdomains.value,
                rewrite_urls: isWordpress.value && rewriteUrls.value,
            },
        });
        pushToast?.(data.message || t('websites.domainEdit.saved'), 'success');
        close();
        router.reload({ preserveScroll: true });
    } catch (error) {
        errorMessage.value = error?.message || t('websites.domainEdit.failed');
        pushToast?.(errorMessage.value, 'error');
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <Teleport to="body">
        <div v-if="modelValue" class="fixed inset-0 z-50" @keydown.esc="close">
            <div class="absolute inset-0 bg-slate-950/45" @click="close"></div>
            <aside class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white text-slate-900 shadow-2xl dark:bg-slate-900 dark:text-slate-100" role="dialog" aria-modal="true" aria-labelledby="domain-settings-title">
                <div class="flex items-start justify-between border-b border-slate-200 p-5 dark:border-slate-800">
                    <div>
                        <h2 id="domain-settings-title" class="text-lg font-semibold text-slate-900 dark:text-white">{{ t('websites.domainEdit.title') }}</h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.subtitle') }}</p>
                    </div>
                    <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" :aria-label="t('websites.runtime.close')" @click="close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="save">
                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                        <p v-if="errorMessage" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:bg-red-500/10 dark:text-red-300" role="alert">{{ errorMessage }}</p>
                        <div>
                            <label for="website-domain" class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ t('websites.domainEdit.domain') }}</label>
                            <input id="website-domain" v-model="domainInput" type="text" autocomplete="off" spellcheck="false" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm dark:border-slate-600 dark:bg-slate-950 dark:text-slate-100" placeholder="example.com" />
                            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.domainHelp') }}</p>
                        </div>

                        <label v-if="canOwnAccount" class="flex items-start gap-2.5 text-sm text-slate-700 dark:text-slate-200">
                            <input v-model="ownAccount" type="checkbox" class="mt-0.5 rounded border-slate-300 dark:border-slate-600" />
                            <span>
                                {{ t('websites.domainEdit.ownAccount') }}
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.ownAccountHelp', { folder: target.root_path }) }}</span>
                            </span>
                        </label>
                        <div v-if="migrating" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5 text-xs text-blue-800 dark:border-blue-800 dark:bg-blue-500/10 dark:text-blue-200">
                            <p class="font-semibold">{{ t('websites.domainEdit.migrateTitle') }}</p>
                            <p class="mt-1">{{ t('websites.domainEdit.migrateHelp') }}</p>
                            <dl v-if="target" class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                                <dt class="opacity-75">{{ t('websites.domainEdit.newAccount') }}</dt>
                                <dd class="break-all font-mono">{{ target.owner }}</dd>
                                <dt class="opacity-75">{{ t('websites.domainEdit.newFolder') }}</dt>
                                <dd class="break-all font-mono">{{ target.root_path }}</dd>
                            </dl>
                            <p v-if="refusal" class="mt-2 font-semibold text-red-700 dark:text-red-300">{{ refusal }}</p>
                        </div>
                        <div v-else-if="!isAlias">
                            <label for="website-root" class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ t('websites.domainEdit.folder') }}</label>
                            <input id="website-root" v-model="rootPathInput" type="text" autocomplete="off" spellcheck="false" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm dark:border-slate-600 dark:bg-slate-950 dark:text-slate-100" :placeholder="`${home}/public_html`" />
                            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.folderHelp', { home: home || '/home/<user>' }) }}</p>
                        </div>
                        <p v-else-if="isAlias" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-300">{{ t('websites.domainEdit.aliasFolder') }}</p>

                        <template v-if="domainChanged || migrating">
                            <label v-if="isPrimary && !migrating" class="flex items-start gap-2.5 text-sm text-slate-700 dark:text-slate-200">
                                <input v-model="includeSubdomains" type="checkbox" class="mt-0.5 rounded border-slate-300 dark:border-slate-600" />
                                <span>
                                    {{ t('websites.domainEdit.subdomains') }}
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.subdomainsHelp', { from: `blog.${oldDomain}`, to: `blog.${newDomain}` }) }}</span>
                                </span>
                            </label>
                            <label v-if="isWordpress && domainChanged" class="flex items-start gap-2.5 text-sm text-slate-700 dark:text-slate-200">
                                <input v-model="rewriteUrls" type="checkbox" class="mt-0.5 rounded border-slate-300 dark:border-slate-600" />
                                <span>
                                    {{ t('websites.domainEdit.rewrite') }}
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t('websites.domainEdit.rewriteHelp') }}</span>
                                </span>
                            </label>
                            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                                <p class="font-semibold">{{ t('websites.domainEdit.beforeTitle') }}</p>
                                <ul class="mt-1 list-disc space-y-0.5 pl-4">
                                    <li v-if="domainChanged">{{ t('websites.domainEdit.noteDns', { to: newDomain }) }}</li>
                                    <li v-if="domainChanged">{{ t('websites.domainEdit.noteOld', { from: oldDomain }) }}</li>
                                    <li v-if="domainChanged">{{ t('websites.domainEdit.noteSsl') }}</li>
                                    <li v-if="migrating">{{ t('websites.domainEdit.noteMove') }}</li>
                                    <li v-if="isPrimary && domainChanged">{{ t('websites.domainEdit.noteWww') }}</li>
                                                                    </ul>
                            </div>
                        </template>
                    </div>
                    <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 p-5 dark:border-slate-800">
                        <button type="button" :disabled="saving" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800" @click="close">{{ t('common.cancel') }}</button>
                        <button type="submit" :disabled="saving || (!domainChanged && !rootChanged && !migrating) || (migrating && !!refusal)" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">{{ saving ? t('websites.runtime.saving') : (domainChanged || migrating ? t('websites.domainEdit.migrate') : t('websites.runtime.save')) }}</button>
                    </div>
                </form>
            </aside>
        </div>
    </Teleport>
</template>
