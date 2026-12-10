<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Check, Copy, TriangleAlert } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { index } from '@/routes/declarations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Déclarations du mois', href: index() }],
    },
});

type Ligne = {
    libelle: string;
    compte: string | null;
    base: number | null;
    taux: string | null;
    montant: number;
};

type Declaration = {
    code: string;
    titre: string;
    applicable: boolean;
    motif: string | null;
    lignes: Ligne[];
    a_payer: number;
    a_confirmer: string[];
};

defineProps<{
    periodes: Option[];
    periode: { id: number; date_debut: string; date_fin: string } | null;
    regime: string | null;
    resultat: {
        echeance: string;
        total: number;
        declarations: Declaration[];
    } | null;
}>();

const { appliquer } = useFiltres(index().url);

// Montant tel qu'il se saisit sur la plateforme : francs entiers, sans espace.
const brut = (valeur: number) => String(Math.round(valeur));

const copie = ref<string | null>(null);

async function copier(cle: string, valeur: number) {
    await navigator.clipboard?.writeText(brut(valeur));
    copie.value = cle;
    setTimeout(() => {
        if (copie.value === cle) {
            copie.value = null;
        }
    }, 1500);
}
</script>

<template>
    <Head title="Déclarations du mois" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
            aide="declarations"
            title="Déclarations du mois"
            description="Montants calculés sur les écritures validées, à recopier sur la plateforme de la DGI. Rien n'est déposé ni comptabilisé ici."
        />

        <NativeSelect
            v-if="periodes.length"
            aria-label="Mois"
            :model-value="periode ? String(periode.id) : ''"
            :options="periodes"
            @update:model-value="(v) => appliquer({ periode: v })"
        />
        <p
            v-else
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Créez d'abord un exercice.
        </p>

        <template v-if="resultat">
            <div
                class="flex flex-wrap items-baseline justify-between gap-2 rounded-xl border bg-muted/50 p-3"
            >
                <div class="text-sm">
                    <div class="text-muted-foreground">
                        À déposer et payer avant le
                        {{ formatDate(resultat.echeance) }} (à confirmer)
                    </div>
                    <div v-if="regime" class="text-muted-foreground">
                        Régime : {{ regime }}
                    </div>
                </div>
                <div class="text-lg font-semibold tabular-nums">
                    {{ formatMontant(resultat.total) }}
                </div>
            </div>

            <section
                v-for="d in resultat.declarations"
                :key="d.code"
                class="rounded-xl border"
                :data-declaration="d.code"
            >
                <h2
                    class="flex items-center justify-between gap-2 border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                >
                    <span>{{ d.titre }}</span>
                    <span v-if="d.applicable" class="tabular-nums">
                        {{ formatMontant(d.a_payer) }}
                    </span>
                </h2>

                <p
                    v-if="!d.applicable"
                    class="p-3 text-sm text-muted-foreground"
                >
                    {{ d.motif }}
                </p>

                <template v-else>
                    <p
                        v-if="!d.lignes.length"
                        class="p-3 text-sm text-muted-foreground"
                    >
                        Rien à déclarer ce mois-ci.
                    </p>

                    <ul class="divide-y text-sm">
                        <li
                            v-for="(l, i) in d.lignes"
                            :key="i"
                            class="flex items-center gap-2 p-2"
                        >
                            <div class="min-w-0 flex-1">
                                <div>{{ l.libelle }}</div>
                                <div
                                    v-if="l.compte || l.base !== null"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    <span v-if="l.compte">
                                        Compte {{ l.compte }}
                                    </span>
                                    <span v-if="l.base !== null">
                                        · base {{ formatMontant(l.base) }}
                                    </span>
                                    <span v-if="l.taux"> · {{ l.taux }} %</span>
                                </div>
                            </div>
                            <span class="tabular-nums">
                                {{ formatMontant(l.montant) }}
                            </span>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="shrink-0"
                                :aria-label="`Copier ${brut(l.montant)}`"
                                @click="copier(`${d.code}-${i}`, l.montant)"
                            >
                                <Check
                                    v-if="copie === `${d.code}-${i}`"
                                    class="size-4"
                                />
                                <Copy v-else class="size-4" />
                            </Button>
                        </li>
                        <li
                            v-if="d.lignes.length"
                            class="flex items-center gap-2 p-2 font-medium"
                        >
                            <span class="flex-1">Montant à payer</span>
                            <span class="tabular-nums">
                                {{ formatMontant(d.a_payer) }}
                            </span>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="shrink-0"
                                :aria-label="`Copier ${brut(d.a_payer)}`"
                                @click="copier(`${d.code}-total`, d.a_payer)"
                            >
                                <Check
                                    v-if="copie === `${d.code}-total`"
                                    class="size-4"
                                />
                                <Copy v-else class="size-4" />
                            </Button>
                        </li>
                    </ul>

                    <ul
                        v-if="d.a_confirmer.length"
                        class="grid gap-1 border-t p-3 text-xs text-amber-700 dark:text-amber-400"
                    >
                        <li
                            v-for="(n, i) in d.a_confirmer"
                            :key="i"
                            class="flex gap-1"
                        >
                            <TriangleAlert class="mt-0.5 size-3 shrink-0" />
                            {{ n }}
                        </li>
                    </ul>
                </template>
            </section>
        </template>
    </div>
</template>
