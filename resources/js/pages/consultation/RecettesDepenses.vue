<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import { formatDate, formatMontant } from '@/lib/format';
import { recettesDepenses } from '@/routes';
import { recettesDepenses as exporterRecettesDepenses } from '@/routes/exports';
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
        smt: {
            seuil: number;
            precedent: string | null;
            eligible: boolean;
            motifs: string[];
            categories: {
                cle: string;
                libelle: string;
                n: number;
                n1: number | null;
                cumul: number;
                depasse: boolean;
            }[];
        } | null;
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
            aide="recettes-depenses"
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
            :exports="{
                excel: exporterRecettesDepenses('xlsx', { query }).url,
                pdf: exporterRecettesDepenses('pdf', { query }).url,
            }"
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

            <section v-if="etat.smt" class="grid gap-2 rounded-xl border p-3">
                <h2 class="flex items-center gap-2 font-medium">
                    <Info class="size-4 text-muted-foreground" />Système minimal
                    de trésorerie
                </h2>
                <p
                    :class="[
                        'text-sm font-medium',
                        etat.smt.eligible
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : 'text-amber-700 dark:text-amber-300',
                    ]"
                >
                    {{
                        etat.smt.eligible
                            ? 'Éligible : aucune catégorie de ressources ne dépasse le seuil.'
                            : 'Système normal : ' +
                              etat.smt.motifs.join(' ; ') +
                              '.'
                    }}
                </p>
                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 text-xs text-muted-foreground"
                >
                    <span
                        >Ressources (seuil
                        {{ formatMontant(etat.smt.seuil) }})</span
                    >
                    <span class="w-24 text-right">Exercice</span>
                    <span class="w-24 text-right">Cumul 2 ex.</span>
                </div>
                <div
                    v-for="c in etat.smt.categories"
                    :key="c.cle"
                    :class="[
                        'grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 border-b border-border/50 py-1.5 text-sm tabular-nums last:border-0',
                        c.depasse &&
                            'font-semibold text-amber-700 dark:text-amber-300',
                    ]"
                >
                    <span>{{ c.libelle }}</span>
                    <span class="w-24 text-right">{{
                        formatMontant(c.n)
                    }}</span>
                    <span class="w-24 text-right">{{
                        c.n1 === null ? '-' : formatMontant(c.cumul)
                    }}</span>
                </div>
                <p class="text-xs text-muted-foreground">
                    SYCEBNL, article 6 : seuil de 30 millions FCFA par
                    catégorie, y compris en cumul sur deux exercices{{
                        etat.smt.precedent
                            ? ` (avec ${etat.smt.precedent})`
                            : ''
                    }}. Calcul sur l'exercice entier. Rattachement des comptes à
                    faire valider ; les exigences des bailleurs sont distinctes.
                </p>
            </section>

            <p class="text-xs text-muted-foreground print:hidden">
                Encaissements et décaissements de la période (caisse, banque,
                monnaie électronique), classés par compte de contrepartie. Les
                virements internes s'annulent.
            </p>
        </template>
    </div>
</template>
