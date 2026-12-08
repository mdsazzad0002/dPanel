<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const props = defineProps({
    fm: {
        type: Object,
        required: true,
    },
});

const paging = computed(() => props.fm.paging);
const atStart = computed(() => paging.value.page <= 1);
const atEnd = computed(() => paging.value.page >= paging.value.lastPage);

const BUTTON = 'rounded border border-slate-200 px-1.5 py-0.5 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:hover:bg-slate-800';
const FIELD = 'rounded border border-slate-200 bg-transparent py-0.5 text-[11px] dark:border-slate-700 dark:bg-slate-900';

function jump(event) {
    const page = Math.min(Math.max(1, Math.trunc(Number(event.target.value)) || 1), paging.value.lastPage);
    event.target.value = page;
    props.fm.goToPage(page);
}
</script>

<template>
    <!-- Hidden while the folder fits on the smallest page. -->
    <nav v-if="paging.total > paging.sizes[0]" class="flex flex-wrap items-center gap-1.5" :aria-label="t('fileManager.pager.label')">
        <button type="button" :class="BUTTON" :disabled="atStart" :aria-label="t('fileManager.pager.first')" :title="t('fileManager.pager.first')" @click="fm.goToPage(1)">
            <i class="bi bi-chevron-double-left rtl:rotate-180 inline-block"></i>
        </button>
        <button type="button" :class="BUTTON" :disabled="atStart" :aria-label="t('fileManager.pager.previous')" :title="t('fileManager.pager.previous')" @click="fm.goToPage(paging.page - 1)">
            <i class="bi bi-chevron-left rtl:rotate-180 inline-block"></i>
        </button>
        <input
            type="number"
            min="1"
            :max="paging.lastPage"
            :value="paging.page"
            :class="[FIELD, 'w-14 px-1 text-center']"
            :aria-label="t('fileManager.pager.page')"
            @change="jump"
        />
        <span>/ {{ paging.lastPage }}</span>
        <button type="button" :class="BUTTON" :disabled="atEnd" :aria-label="t('fileManager.pager.next')" :title="t('fileManager.pager.next')" @click="fm.goToPage(paging.page + 1)">
            <i class="bi bi-chevron-right rtl:rotate-180 inline-block"></i>
        </button>
        <button type="button" :class="BUTTON" :disabled="atEnd" :aria-label="t('fileManager.pager.last')" :title="t('fileManager.pager.last')" @click="fm.goToPage(paging.lastPage)">
            <i class="bi bi-chevron-double-right rtl:rotate-180 inline-block"></i>
        </button>
        <label class="ms-2 flex items-center gap-1">
            {{ t('fileManager.pager.perPage') }}
            <select :value="paging.perPage" :class="[FIELD, 'ps-1.5 pe-7']" @change="fm.setPageSize(Number($event.target.value))">
                <option v-for="size in paging.sizes" :key="size" :value="size">{{ size }}</option>
            </select>
        </label>
    </nav>
</template>
