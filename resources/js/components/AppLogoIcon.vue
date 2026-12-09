<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        fill="none"
        stroke="currentColor"
        stroke-linecap="round"
        :class="className"
        v-bind="$attrs"
    >
        <rect x="4" y="4" width="32" height="32" rx="4" stroke-width="3.5" />
        <path
            d="M20 4v32M10 14h6M24 14h6M10 21h6M24 21h6M10 28h6M24 28h6"
            stroke-width="3"
        />
    </svg>
</template>
