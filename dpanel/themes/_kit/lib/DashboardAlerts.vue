<script setup>
import { Link } from '@inertiajs/vue3';
import { useText } from './text';

defineProps({ alerts: { type: Array, required: true }, error: { type: String, default: null } });
const text = useText();
</script>

<!-- Nothing at all when all is well. -->
<template>
    <div v-if="error || alerts.length" class="mb-4 space-y-2">
        <p v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>
        <ul v-if="alerts.length" :aria-label="text('needsAttention')" class="flex flex-wrap gap-2">
            <li v-for="alert in alerts" :key="alert.id" :title="alert.note" class="flex min-w-0 flex-1 basis-72 items-center gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-sm text-amber-900 dark:border-amber-500/25 dark:bg-amber-500/10 dark:text-amber-200">
                <i class="bi bi-exclamation-triangle shrink-0"></i>
                <span class="min-w-0 flex-1">{{ alert.line }}</span>
                <Link v-if="alert.href" :href="alert.href" class="shrink-0 font-semibold underline underline-offset-2">{{ text('open') }}</Link>
            </li>
        </ul>
    </div>
</template>
