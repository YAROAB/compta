<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import { formatDate, formatMontant } from '@/lib/format';
import { recettesDepenses } from '@/routes';
import { exportMethod } from '@/routes/recettes-depenses';
import type { ExerciceOption, FiltresPeriode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Recettes et dépenses', href: recettesDepenses() },
        ],
    },
});

type Rubrique = { rubrique: string; libelle: string; montant: number };

const props = defineProps<{
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    query: Record<string, string>;
    etat: {
        recettes: Rubrique[];
        depenses: Rubrique[];
        total_recettes: number;
        total_depenses: number;
        tresorerie: {
            numero: string;
            libelle: string;
            ouverture: number;
            cloture: number;
        }[];
        ouverture: number;
        cloture: number;
        smt: { ressources: number; seuil: number } | null;
    } | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const solde = computed(() =>
    props.etat ? props.etat.total_recettes - props.etat.total_depenses : 0,
);

const sections = computed(() =>
    props.etat
        ? [
              {
                  titre: 'Recettes',
                  lignes: props.etat.recettes,
                  total: props.etat.total_recettes,
              },
              {
                  titre: 'Dépenses',
                  lignes: props.etat.depenses,
                  total: props.etat.total_depenses,
              },
          ]
        : [],
);
</script>

<template>
    <Head title="Recettes et dépenses" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
            title="Recettes et dépenses"
            :description="
                filtres
                    ? `${organisation?.nom} · du ${formatDate(filtres.du)} au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire (brouillard inclus)' : ''}`
                    : 'Aucun exercice'
            "
        />

        <FiltrePeriode
            v-if="filtres"
            :url="recettesDepenses().url"
            :exercices="exercices"
            :filtres="filtres"
            :export="exportMethod({ query }).url"
        />

        <template v-if="etat">
            <div class="grid grid-cols-3 gap-2 text-sm">
                <div class="rounded-xl border p-3">
                    <p class="text-muted-foreground">Recettes</p>
                    <p class="font-semibold tabular-nums">
                        {{ formatMontant(etat.total_recettes) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-muted-foreground">Dépenses</p>
                    <p class="font-semibold tabular-nums">
                        {{ formatMontant(etat.total_depenses) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-muted-foreground">Solde</p>
                    <p
                        :class="[
                            'font-semibold tabular-nums',
                            solde < 0 && 'text-destructive',
                        ]"
                    >
                        {{ formatMontant(solde) }}
                    </p>
                </div>
            </div>

            <section
                v-for="s in sections"
                :key="s.titre"
                class="grid gap-1 rounded-xl border p-3"
            >
                <h2 class="font-medium">{{ s.titre }}</h2>
                <p
                    v-if="!s.lignes.length"
                    class="text-sm text-muted-foreground"
                >
                    Aucune sur la période.
                </p>
                <div
                    v-for="l in s.lignes"
                    :key="l.rubrique"
                    class="flex items-baseline gap-2 border-b border-border/50 py-1.5 text-sm last:border-0"
                >
                    <span
                        class="w-6 shrink-0 font-mono text-xs text-muted-foreground"
                    >
                        {{ l.rubrique }}
                    </span>
                    <span class="min-w-0 flex-1">{{ l.libelle }}</span>
                    <span class="tabular-nums">{{
                        formatMontant(l.montant)
                    }}</span>
                </div>
                <div
                    class="flex justify-between pt-1 text-sm font-semibold tabular-nums"
                >
                    <span>Total {{ s.titre.toLowerCase() }}</span>
                    <span>{{ formatMontant(s.total) }}</span>
                </div>
            </section>

            <section class="grid gap-1 rounded-xl border p-3">
                <h2 class="font-medium">Situation de la trésorerie</h2>
                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 text-xs text-muted-foreground"
                >
                    <span>Compte</span>
                    <span class="text-right">Début</span>
                    <span class="text-right">Fin</span>
                </div>
                <div
                    v-for="c in etat.tresorerie"
                    :key="c.numero"
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 border-b border-border/50 py-1.5 text-sm tabular-nums"
                >
                    <span class="truncate">
                        <span class="font-mono text-xs text-muted-foreground">{{
                            c.numero
                        }}</span>
                        {{ c.libelle }}
                    </span>
                    <span class="text-right">{{
                        formatMontant(c.ouverture)
                    }}</span>
                    <span class="text-right">{{
                        formatMontant(c.cloture)
                    }}</span>
                </div>
                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 pt-1 text-sm font-semibold tabular-nums"
                >
                    <span>Total</span>
                    <span class="text-right">{{
                        formatMontant(etat.ouverture)
                    }}</span>
                    <span class="text-right">{{
                        formatMontant(etat.cloture)
                    }}</span>
                </div>
            </section>

            <div
                v-if="etat.smt"
                class="flex gap-2 rounded-xl border p-3 text-sm print:hidden"
            >
                <Info class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                <p>
                    Système minimal de trésorerie : subventions, dons et legs de
                    l'exercice
                    <strong>{{ formatMontant(etat.smt.ressources) }}</strong>
                    pour un seuil de {{ formatMontant(etat.smt.seuil) }}.
                    {{
                        etat.smt.ressources <= etat.smt.seuil
                            ? "L'association peut présenter cet état avec un bilan simplifié."
                            : "Seuil dépassé : le système normal s'applique (bilan, compte de résultat, flux de trésorerie)."
                    }}
                    Seuil à confirmer avec votre expert-comptable.
                </p>
            </div>

            <p class="text-xs text-muted-foreground print:hidden">
                Encaissements et décaissements de la période (caisse, banque,
                monnaie électronique), classés par compte de contrepartie. Les
                virements internes s'annulent.
            </p>
        </template>
    </div>
</template>
