<script setup>
import { computed } from 'vue';
import DefaultGuestLayout from '@/Layouts/Default/GuestLayout.vue';
import ThemeBoundary from '@/theme/ThemeBoundary.vue';
import { getLayoutOverride } from '@/theme/registry';

const customLayout = computed(() => getLayoutOverride('guest'));
</script>

<template>
    <ThemeBoundary v-if="customLayout" label="layouts.guest">
        <component :is="customLayout" v-bind="$attrs">
            <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                <slot :name="slotName" v-bind="slotProps || {}" />
            </template>
        </component>
        <template #fallback>
            <DefaultGuestLayout v-bind="$attrs">
                <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
                    <slot :name="slotName" v-bind="slotProps || {}" />
                </template>
            </DefaultGuestLayout>
        </template>
    </ThemeBoundary>

    <DefaultGuestLayout v-else v-bind="$attrs">
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </DefaultGuestLayout>
</template>
