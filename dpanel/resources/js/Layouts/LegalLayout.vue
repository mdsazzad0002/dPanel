<script setup>
import { computed } from 'vue';
import DefaultLegalLayout from '@/Layouts/Default/LegalLayout.vue';
import ThemeBoundary from '@/theme/ThemeBoundary.vue';
import { getLayoutOverride } from '@/theme/registry';

const customLayout = computed(() => getLayoutOverride('legal'));
</script>

<template>
    <ThemeBoundary v-if="customLayout" label="layouts.legal">
        <component :is="customLayout" v-bind="$attrs">
            <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                <slot :name="slotName" v-bind="slotProps || {}" />
            </template>
        </component>
        <template #fallback>
            <DefaultLegalLayout v-bind="$attrs">
                <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                    <slot :name="slotName" v-bind="slotProps || {}" />
                </template>
            </DefaultLegalLayout>
        </template>
    </ThemeBoundary>

    <DefaultLegalLayout v-else v-bind="$attrs">
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </DefaultLegalLayout>
</template>
