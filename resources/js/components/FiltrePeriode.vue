<script setup lang="ts">
import { Download, Printer } from '@lucide/vue';
import { computed } from 'vue';
import BoutonsExport from '@/components/BoutonsExport.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import type { ExerciceOption, FiltresPeriode } from '@/types';

/**
 * Exercice, dates et brouillard d'une consultation, avec export et
 * impression. Masqué à l'impression.
 */
const props = defineProps<{
    url: string;
    exercices: ExerciceOption[];
    filtres: FiltresPeriode;
    export?: string;
    /** Liens Excel et PDF de l'état. */
    exports?: { excel: string; pdf: string };
    extra?: Record<string, string | number | null>;
}>();

const { appliquer } = useFiltres(props.url);

const exercice = computed(() =>
    props.exercices.find((e) => e.value === String(props.filtres.exercice)),
);

function changer(champ: string, valeur: string | boolean | null) {
    const filtres: Record<string, string | number | null> = {
        ...props.extra,
        exercice: props.filtres.exercice,
        du: props.filtres.du,
        au: props.filtres.au,
        brouillard: props.filtres.brouillard ? 1 : null,
    };

    if (champ === 'exercice') {
        // Nouvel exercice : on repart de ses dates complètes.
        filtres.du = null;
        filtres.au = null;
    }

    filtres[champ] = typeof valeur === 'boolean' ? (valeur ? 1 : null) : valeur;
    appliquer(filtres);
}

function imprimer() {
    window.print();
}
</script>

<template>
    <div class="grid gap-2 print:hidden">
        <div
            class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 sm:grid-cols-[8rem_minmax(0,1fr)_minmax(0,1fr)]"
        >
            <NativeSelect
                aria-label="Exercice"
                class="col-span-2 sm:col-span-1"
                :model-value="String(filtres.exercice)"
                :options="exercices"
                @update:model-value="(v) => changer('exercice', v)"
            />
            <Input
                type="date"
                aria-label="Du"
                class="min-w-0"
                :model-value="filtres.du"
                :min="exercice?.date_debut"
                :max="exercice?.date_fin"
                @change="
                    (e: Event) =>
                        changer('du', (e.target as HTMLInputElement).value)
                "
            />
            <Input
                type="date"
                aria-label="Au"
                class="min-w-0"
                :model-value="filtres.au"
                :min="exercice?.date_debut"
                :max="exercice?.date_fin"
                @change="
                    (e: Event) =>
                        changer('au', (e.target as HTMLInputElement).value)
                "
            />
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="mr-auto flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    class="size-4"
                    :checked="filtres.brouillard"
                    @change="
                        (e: Event) =>
                            changer(
                                'brouillard',
                                (e.target as HTMLInputElement).checked,
                            )
                    "
                />
                Inclure le brouillard
            </label>
            <BoutonsExport
                v-if="props.exports"
                :excel="props.exports.excel"
                :pdf="props.exports.pdf"
            />
            <Button v-if="props.export" as-child variant="outline" size="sm">
                <a :href="props.export"><Download />CSV</a>
            </Button>
            <Button variant="outline" size="sm" @click="imprimer">
                <Printer />Imprimer
            </Button>
        </div>
    </div>
</template>
