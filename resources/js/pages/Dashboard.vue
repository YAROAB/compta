<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CalendarRange, NotebookPen } from '@lucide/vue';
import { computed, ref } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMois, formatMontant } from '@/lib/format';
import { dashboard } from '@/routes';
import type { ExerciceOption, FiltresPeriode } from '@/types';
import { create as saisir, index as ecritures } from '@/routes/ecritures';
import { index as listeExercices, show } from '@/routes/exercices';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tableau de bord', href: dashboard() }],
    },
});

type Mois = {
    mois: string;
    produits: number;
    charges: number;
    resultat: number;
    tresorerie: number;
};

const props = defineProps<{
    exerciceEnCours: {
        id: number;
        libelle: string;
        date_debut: string;
        date_fin: string;
    } | null;
    nombreExercices: number;
    nombreBrouillard: number;
    peutSaisir: boolean;
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    libelleActivite: string;
    indicateurs: {
        activite: number;
        produits: number;
        charges: number;
        resultat: number;
        tresorerie: number;
        creances_clients: number;
        dettes_fournisseurs: number;
        dettes_fiscales_sociales: number;
        mois: Mois[];
    } | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);
const devise = computed(() => organisation.value?.devise ?? 'XOF');
const benevole = computed(() => organisation.value?.referentiel === 'sycebnl');

function montant(valeur: number): string {
    return `${formatMontant(valeur, devise.value)} ${devise.value === 'XOF' ? 'FCFA' : devise.value}`;
}

/** Libellé court du mois : « janv. », « févr. »… */
const moisCourt = new Intl.DateTimeFormat('fr-FR', {
    month: 'short',
    timeZone: 'UTC',
});

function etiquette(iso: string): string {
    return moisCourt.format(new Date(`${iso}T00:00:00Z`)).replace('.', '');
}

// Graphique : barres groupées produits / charges par mois, une seule échelle.
const hauteur = 160;
const largeurMois = 40;
const largeurBarre = 14;

const mois = computed(() => props.indicateurs?.mois ?? []);
const maximum = computed(() =>
    Math.max(1, ...mois.value.flatMap((m) => [m.produits, m.charges])),
);

function h(valeur: number): number {
    return (Math.max(0, valeur) / maximum.value) * hauteur;
}

const selection = ref<number | null>(null);
const moisChoisi = computed(() =>
    selection.value === null ? null : mois.value[selection.value],
);
</script>

<template>
    <Head title="Tableau de bord" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-4">
        <Heading
            aide="tableau-de-bord"
            :title="organisation?.nom ?? 'Tableau de bord'"
            :description="organisation?.referentiel_label"
        />

        <section class="rounded-xl border p-4">
            <div class="flex items-start gap-3">
                <CalendarRange class="mt-0.5 size-5 text-muted-foreground" />
                <div class="flex-1">
                    <template v-if="exerciceEnCours">
                        <p class="font-medium">
                            Exercice {{ exerciceEnCours.libelle }} en cours
                        </p>
                        <p class="text-sm text-muted-foreground">
                            Du {{ formatDate(exerciceEnCours.date_debut) }} au
                            {{ formatDate(exerciceEnCours.date_fin) }}
                        </p>
                    </template>
                    <template v-else>
                        <p class="font-medium">Aucun exercice en cours</p>
                        <p class="text-sm text-muted-foreground">
                            Créez l'exercice de l'année pour commencer la
                            saisie.
                        </p>
                    </template>
                </div>
                <Button as-child size="sm" variant="outline">
                    <Link
                        :href="
                            exerciceEnCours
                                ? show(exerciceEnCours.id)
                                : listeExercices()
                        "
                    >
                        {{ exerciceEnCours ? 'Voir' : 'Créer' }}
                    </Link>
                </Button>
            </div>
        </section>

        <section
            v-if="exerciceEnCours"
            class="flex items-start gap-3 rounded-xl border p-4"
        >
            <NotebookPen class="mt-0.5 size-5 text-muted-foreground" />
            <div class="flex-1">
                <p class="font-medium">Écritures</p>
                <Link
                    v-if="nombreBrouillard"
                    :href="ecritures({ query: { statut: 'brouillard' } })"
                    class="text-sm text-amber-700 underline dark:text-amber-300"
                >
                    {{ nombreBrouillard }} au brouillard à valider
                </Link>
                <p v-else class="text-sm text-muted-foreground">
                    Aucun brouillard en attente.
                </p>
            </div>
            <Button v-if="peutSaisir" as-child size="sm">
                <Link :href="saisir()">Saisir</Link>
            </Button>
        </section>
        <template v-if="indicateurs && filtres">
            <FiltrePeriode
                :url="dashboard().url"
                :exercices="exercices"
                :filtres="filtres"
            />

            <p class="-mt-4 text-sm text-muted-foreground">
                Du {{ formatDate(filtres.du) }} au {{ formatDate(filtres.au) }}
                {{
                    filtres.brouillard
                        ? '· provisoire (brouillard inclus)'
                        : '· écritures validées'
                }}
            </p>

            <section class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div class="rounded-xl border p-3">
                    <p class="text-sm text-muted-foreground">
                        {{ libelleActivite }}
                    </p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatMontant(indicateurs.activite, devise) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-sm text-muted-foreground">Charges</p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatMontant(indicateurs.charges, devise) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-sm text-muted-foreground">
                        {{
                            indicateurs.resultat >= 0
                                ? benevole
                                    ? 'Excédent'
                                    : 'Bénéfice'
                                : benevole
                                  ? 'Déficit'
                                  : 'Perte'
                        }}
                    </p>
                    <p
                        class="text-lg font-semibold tabular-nums"
                        :class="
                            indicateurs.resultat < 0
                                ? 'text-red-700 dark:text-red-300'
                                : ''
                        "
                    >
                        {{ formatMontant(indicateurs.resultat, devise) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-sm text-muted-foreground">
                        Trésorerie nette
                    </p>
                    <p
                        class="text-lg font-semibold tabular-nums"
                        :class="
                            indicateurs.tresorerie < 0
                                ? 'text-red-700 dark:text-red-300'
                                : ''
                        "
                    >
                        {{ formatMontant(indicateurs.tresorerie, devise) }}
                    </p>
                </div>
            </section>

            <section class="rounded-xl border p-4">
                <h2 class="mb-2 font-medium">Créances et dettes</h2>
                <dl class="grid gap-1 text-sm">
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Créances clients (41)
                        </dt>
                        <dd class="tabular-nums">
                            {{ montant(indicateurs.creances_clients) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Dettes fournisseurs (40)
                        </dt>
                        <dd class="tabular-nums">
                            {{ montant(indicateurs.dettes_fournisseurs) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Dettes fiscales et sociales (42 à 44)
                        </dt>
                        <dd class="tabular-nums">
                            {{ montant(indicateurs.dettes_fiscales_sociales) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section v-if="mois.length" class="rounded-xl border p-4">
                <h2 class="font-medium">Produits et charges par mois</h2>
                <div class="mt-1 flex gap-4 text-xs text-muted-foreground">
                    <span class="flex items-center gap-1">
                        <span class="size-2.5 rounded-sm bg-chart-2" />
                        Produits
                    </span>
                    <span class="flex items-center gap-1">
                        <span class="size-2.5 rounded-sm bg-chart-1" />
                        Charges
                    </span>
                </div>

                <div class="mt-3 overflow-x-auto">
                    <svg
                        :viewBox="`0 0 ${mois.length * largeurMois} ${hauteur + 20}`"
                        :width="mois.length * largeurMois"
                        :height="hauteur + 20"
                        class="max-w-none"
                        role="img"
                        aria-label="Produits et charges par mois"
                    >
                        <line
                            x1="0"
                            :x2="mois.length * largeurMois"
                            :y1="hauteur"
                            :y2="hauteur"
                            class="stroke-border"
                        />
                        <g
                            v-for="(m, i) in mois"
                            :key="m.mois"
                            class="cursor-pointer"
                            @click="selection = selection === i ? null : i"
                            @mouseenter="selection = i"
                        >
                            <title>
                                {{ formatMois(m.mois) }} : produits
                                {{ formatMontant(m.produits, devise) }}, charges
                                {{ formatMontant(m.charges, devise) }}
                            </title>
                            <rect
                                :x="i * largeurMois"
                                y="0"
                                :width="largeurMois"
                                :height="hauteur + 20"
                                :class="
                                    selection === i
                                        ? 'fill-muted'
                                        : 'fill-transparent'
                                "
                            />
                            <rect
                                :x="i * largeurMois + 5"
                                :y="hauteur - h(m.produits)"
                                :width="largeurBarre"
                                :height="h(m.produits)"
                                rx="2"
                                class="fill-chart-2"
                            />
                            <rect
                                :x="i * largeurMois + 7 + largeurBarre"
                                :y="hauteur - h(m.charges)"
                                :width="largeurBarre"
                                :height="h(m.charges)"
                                rx="2"
                                class="fill-chart-1"
                            />
                            <text
                                :x="i * largeurMois + largeurMois / 2"
                                :y="hauteur + 14"
                                text-anchor="middle"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ etiquette(m.mois) }}
                            </text>
                        </g>
                    </svg>
                </div>

                <dl
                    v-if="moisChoisi"
                    class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm"
                >
                    <dt class="col-span-2 font-medium capitalize">
                        {{ formatMois(moisChoisi.mois) }}
                    </dt>
                    <dt class="text-muted-foreground">Produits</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(moisChoisi.produits, devise) }}
                    </dd>
                    <dt class="text-muted-foreground">Charges</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(moisChoisi.charges, devise) }}
                    </dd>
                    <dt class="text-muted-foreground">Résultat du mois</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(moisChoisi.resultat, devise) }}
                    </dd>
                    <dt class="text-muted-foreground">
                        Trésorerie fin de mois
                    </dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(moisChoisi.tresorerie, devise) }}
                    </dd>
                </dl>
                <p v-else class="mt-2 text-xs text-muted-foreground">
                    Touchez un mois pour voir le détail.
                </p>

                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-muted-foreground">
                        Tableau mensuel
                    </summary>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full tabular-nums">
                            <thead class="text-xs text-muted-foreground">
                                <tr>
                                    <th class="py-1 text-left font-normal">
                                        Mois
                                    </th>
                                    <th class="text-right font-normal">
                                        Produits
                                    </th>
                                    <th class="text-right font-normal">
                                        Charges
                                    </th>
                                    <th class="text-right font-normal">
                                        Résultat
                                    </th>
                                    <th class="text-right font-normal">
                                        Trésorerie
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="m in mois"
                                    :key="m.mois"
                                    class="border-t"
                                >
                                    <td class="py-1 pr-2">
                                        {{ etiquette(m.mois) }}
                                    </td>
                                    <td class="pl-2 text-right">
                                        {{ formatMontant(m.produits, devise) }}
                                    </td>
                                    <td class="pl-2 text-right">
                                        {{ formatMontant(m.charges, devise) }}
                                    </td>
                                    <td class="pl-2 text-right">
                                        {{ formatMontant(m.resultat, devise) }}
                                    </td>
                                    <td class="pl-2 text-right">
                                        {{
                                            formatMontant(m.tresorerie, devise)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>

            <p class="text-xs text-muted-foreground">
                Montants en {{ devise === 'XOF' ? 'FCFA' : devise }}. Charges :
                classe 6 et charges HAO ; trésorerie nette : comptes 50 à 58,
                concours bancaires déduits.
            </p>
        </template>
    </div>
</template>
