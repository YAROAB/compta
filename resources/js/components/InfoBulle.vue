<script setup lang="ts">
import { Info } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { useInfobulles } from '@/composables/useInfobulles';
import type { AideCle } from '@/lib/aides';
import { aides } from '@/lib/aides';

const props = defineProps<{ aide: AideCle; titre: string }>();

const { actives } = useInfobulles();
const contenu = computed(() => aides[props.aide]);

const racine = ref<HTMLElement | null>(null);
const id = useId();

// Ouverte au survol ou au focus ; un clic (ou un appui sur mobile) l'épingle.
const survol = ref(false);
const epinglee = ref(false);
const ouverte = computed(() => survol.value || epinglee.value);

function fermer() {
    survol.value = false;
    epinglee.value = false;
}

function dehors(e: Event) {
    if (!racine.value?.contains(e.target as Node)) {
        fermer();
    }
}

function clavier(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        fermer();
    }
}

watch(ouverte, (valeur) => {
    const action = valeur ? 'addEventListener' : 'removeEventListener';
    document[action]('pointerdown', dehors);
    document[action]('keydown', clavier as EventListener);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', dehors);
    document.removeEventListener('keydown', clavier as EventListener);
});
</script>

<template>
    <span v-if="actives" ref="racine" class="inline-flex">
        <button
            type="button"
            class="inline-flex size-6 items-center justify-center rounded-full text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-label="`Aide : ${titre}`"
            :aria-expanded="ouverte"
            :aria-describedby="ouverte ? id : undefined"
            @mouseenter="survol = true"
            @mouseleave="survol = false"
            @focus="survol = true"
            @blur="survol = false"
            @click="epinglee = !epinglee"
        >
            <Info class="size-4" />
        </button>

        <!-- Placée sous le titre (parent en position relative) : tient sur un écran de 412 px. -->
        <span
            v-if="ouverte"
            :id="id"
            role="tooltip"
            class="absolute top-full left-0 z-30 mt-1 block w-80 max-w-[calc(100vw-2rem)] rounded-lg border bg-popover p-3 text-left text-sm font-normal tracking-normal text-popover-foreground shadow-md"
        >
            <span class="block font-medium">Le principe</span>
            <span class="mt-0.5 block text-muted-foreground">
                {{ contenu.principe }}
            </span>
            <span class="mt-2 block font-medium">
                D'où viennent les données
            </span>
            <span class="mt-0.5 block text-muted-foreground">
                {{ contenu.source }}
            </span>
        </span>
    </span>
</template>
