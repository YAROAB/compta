<script setup lang="ts">
import InfoBulle from '@/components/InfoBulle.vue';
import type { AideCle } from '@/lib/aides';

type Props = {
    title: string;
    description?: string;
    /** Module expliqué par l'infobulle à côté du titre. */
    aide?: AideCle;
    variant?: 'default' | 'small';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});
</script>

<template>
    <header :class="variant === 'small' ? '' : 'mb-8 space-y-0.5'">
        <h2
            :class="[
                'relative',
                variant === 'small'
                    ? 'mb-0.5 text-base font-medium'
                    : 'text-xl font-semibold tracking-tight',
            ]"
        >
            {{ title }}
            <InfoBulle
                v-if="aide"
                :aide="aide"
                :titre="title"
                class="align-middle"
            />
        </h2>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
