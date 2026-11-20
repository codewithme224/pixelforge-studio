<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ className?: HTMLAttributes['class'] }>();
</script>

<!-- Pixelforge Studio mark: three pixels and a spark where the fourth would be. One colour (currentColor). -->
<template>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" :class="className" v-bind="$attrs" aria-hidden="true">
        <rect x="3" y="3" width="11" height="11" rx="2.5" />
        <rect x="3" y="18" width="11" height="11" rx="2.5" />
        <rect x="18" y="18" width="11" height="11" rx="2.5" />
        <path d="M23.5 2.5c.75 4.1 1.9 5.25 6 6-4.1.75-5.25 1.9-6 6-.75-4.1-1.9-5.25-6-6 4.1-.75 5.25-1.9 6-6Z" />
    </svg>
</template>
