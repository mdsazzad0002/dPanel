<script setup>
import { useI18n } from 'vue-i18n';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import { usePanelAuth, usePanelRoute } from '@/theme/composables';

const { t } = useI18n();
const { panelRoute } = usePanelRoute();
const { roles: userRoles, permissions: userPermissions } = usePanelAuth();
</script>

<template>
    <Dropdown align="right" width="48">
        <template #trigger>
            <button
                type="button"
                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80"
                :aria-label="t('layout.quickActions')"
                :title="t('layout.quickActions')"
            >
                <i class="bi bi-plus-lg text-xs"></i>
            </button>
        </template>
        <template #content>
            <DropdownLink v-if="userRoles.includes('admin') || userRoles.includes('reseller') || userPermissions.includes('manage_websites')" :href="panelRoute('websites.create')">
                <i class="bi bi-globe mr-2"></i>{{ t('layout.newWebsite') }}
            </DropdownLink>
            <DropdownLink v-if="userRoles.includes('admin') || userRoles.includes('reseller') || userPermissions.includes('manage_email')" :href="panelRoute('emails.create')">
                <i class="bi bi-envelope mr-2"></i>{{ t('layout.newEmail') }}
            </DropdownLink>
            <DropdownLink v-if="userRoles.includes('admin') || userRoles.includes('reseller')" :href="panelRoute('databases.create')">
                <i class="bi bi-database mr-2"></i>{{ t('layout.newDatabase') }}
            </DropdownLink>
            <div class="border-t border-slate-200 dark:border-slate-700"></div>
            <DropdownLink v-if="userRoles.includes('admin') || userRoles.includes('reseller')" :href="panelRoute('users.manage')">
                <i class="bi bi-person-plus mr-2"></i>{{ t('layout.newUser') }}
            </DropdownLink>
        </template>
    </Dropdown>
</template>
