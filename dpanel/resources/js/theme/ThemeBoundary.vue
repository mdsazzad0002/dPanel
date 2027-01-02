<script setup>
import { onErrorCaptured, ref } from 'vue';
import { themeRegistry, triggerThemeFallback } from './registry';

const props = defineProps({
    label: { type: String, default: 'theme' },
});

const failed = ref(false);

onErrorCaptured((error, _instance, info) => {
    failed.value = true;
    const message = `Runtime error in ${props.label}${info ? ` (${info})` : ''}: ${error?.message || error}`;
    triggerThemeFallback(message, {
        slug: themeRegistry.activeSlug,
        release: themeRegistry.release,
    });
    // Stop propagation so the panel renders the built-in fallback instead of crashing.
    return false;
});
</script>

<template>
    <slot v-if="!failed && themeRegistry.status === 'ready'" />
    <slot v-else name="fallback" />
</template>
