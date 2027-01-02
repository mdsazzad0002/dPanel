<script setup>
import { computed } from 'vue';
import { ICONS } from '../lib/icons';

// `name` is a key of lib/icons.js; a page without its own drawing keeps the panel's icon.
const props = defineProps({
    name: { type: String, required: true },
    fallback: { type: String, default: 'bi bi-grid' },
});

const drawing = computed(() => ICONS[props.name]);
</script>

<template>
    <svg v-if="drawing" class="jm-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" v-html="drawing"></svg>
    <i v-else :class="['jm-icon inline-flex items-center justify-center', fallback]" aria-hidden="true"></i>
</template>
