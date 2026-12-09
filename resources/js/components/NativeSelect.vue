<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

/**
 * Liste déroulante native : sur mobile, elle ouvre le sélecteur du système,
 * plus rapide et plus lisible qu'une liste dessinée en JavaScript.
 */
defineProps<{
    options: Option[];
    defaultValue?: string | null;
    placeholder?: string;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <select
        :class="
            cn(
                'h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30',
                $props.class,
            )
        "
    >
        <option v-if="placeholder" value="" :selected="!defaultValue">
            {{ placeholder }}
        </option>
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :selected="option.value === defaultValue"
        >
            {{ option.label }}
        </option>
    </select>
</template>
