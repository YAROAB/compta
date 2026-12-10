<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { FileText, Printer, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import BoutonsExport from '@/components/BoutonsExport.vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, notes } from '@/routes/etats';
import { etatsFinanciers as exporterEtats } from '@/routes/exports';
import type { ExerciceOption, FiltresPeriode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'États financiers', href: index() }],
    },
});

type Ligne = {
    ref: string;
    libelle: string;
    total: boolean;
    brut: number;
    amort: number;
    net: number;
    net_n1: number | null;
};

const props = defineProps<{
    referentiel: 'syscohada' | 'sycebnl';
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    exercicePrecedent: string | null;
    etats: {
        actif: Ligne[];
        passif: Ligne[];
        resultat: Ligne[];
        tft: Ligne[];
        non_classes: { numero: string; libelle: string; solde: number }[];
    } | null;
}>();

const norme = computed(() =>
    props.referentiel === 'sycebnl' ? 'SYCEBNL' : 'SYSCOHADA révisé',
);

const page = usePage();
const organisation = computed(() => page.props.organisation);

const onglets = [
    { cle: 'actif', titre: 'Bilan actif' },
    { cle: 'passif', titre: 'Bilan passif' },
    { cle: 'resultat', titre: 'Compte de résultat' },
    { cle: 'tft', titre: 'Flux de trésorerie' },
] as const;
const onglet = ref<'actif' | 'passif' | 'resultat' | 'tft'>('actif');

const lignes = computed(() => props.etats?.[onglet.value] ?? []);
const titre = computed(
    () => onglets.find((o) => o.cle === onglet.value)?.titre ?? '',
);

const totalActif = computed(
    () => props.etats?.actif.find((l) => l.ref === 'BZ')?.net ?? 0,
);
const totalPassif = computed(
    () => props.etats?.passif.find((l) => l.ref === 'DZ')?.net ?? 0,
);
const fluxNonVentiles = computed(
    () => props.etats?.tft.find((l) => l.ref === 'FR')?.net ?? 0,
);
const equilibre = computed(
    () =>
        Math.round(totalActif.value * 100) ===
        Math.round(totalPassif.value * 100),
);

const { appliquer } = useFiltres(index().url);

function changer(
    champ: 'exercice' | 'au' | 'brouillard',
    valeur: string | boolean,
) {
    if (!props.filtres) {
        return;
    }

    appliquer({
        exercice:
            champ === 'exercice' ? String(valeur) : props.filtres.exercice,
        au:
            champ === 'exercice'
                ? null
                : champ === 'au'
                  ? String(valeur)
                  : props.filtres.au,
        brouillard: (champ === 'brouillard' ? valeur : props.filtres.brouillard)
            ? 1
            : null,
    });
}

const exportQuery = computed(() =>
    props.filtres
        ? {
              exercice: props.filtres.exercice,
              au: props.filtres.au,
              ...(props.filtres.brouillard ? { brouillard: 1 } : {}),
          }
        : {},
);

function imprimer() {
    window.print();
}

const m = (v: number | null) =>
    v === null ? '' : v === 0 ? '-' : formatMontant(v);
</script>

<template>
    <Head title="États financiers" />

    <div class="mx-auto grid w-full max-w-5xl gap-4 p-4">
        <Heading
            aide="etats"
            :title="`${titre} · ${norme}`"
            :description="
                filtres
                    ? `${organisation?.nom} · exercice arrêté au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire' : ''}`
                    : 'Aucun exercice'
            "
        />

        <template v-if="filtres && etats">
            <div class="grid gap-2 print:hidden">
                <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2">
                    <NativeSelect
                        aria-label="Exercice"
                        :model-value="String(filtres.exercice)"
                        :options="exercices"
                        @update:model-value="(v) => changer('exercice', v)"
                    />
                    <Input
                        type="date"
                        aria-label="Arrêté au"
                        class="min-w-0"
                        :model-value="filtres.au"
                        @change="
                            (e: Event) =>
                                changer(
                                    'au',
                                    (e.target as HTMLInputElement).value,
                                )
                        "
                    />
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="flex items-center gap-2 text-sm">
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
                    <div class="flex flex-wrap gap-2">
                        <BoutonsExport
                            :excel="
                                exporterEtats('xlsx', { query: exportQuery })
                                    .url
                            "
                            :pdf="
                                exporterEtats('pdf', { query: exportQuery }).url
                            "
                        />
                        <Button as-child variant="outline" size="sm">
                            <Link
                                :href="
                                    notes({
                                        query: { exercice: filtres.exercice },
                                    })
                                "
                            >
                                <FileText />Notes annexes
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" @click="imprimer">
                            <Printer />Imprimer
                        </Button>
                    </div>
                </div>
                <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                    <button
                        v-for="o in onglets"
                        :key="o.cle"
                        type="button"
                        :class="
                            cn(
                                'shrink-0 rounded-full border px-3 py-1 text-sm',
                                o.cle === onglet
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'hover:bg-muted',
                            )
                        "
                        @click="onglet = o.cle"
                    >
                        {{ o.titre }}
                    </button>
                </nav>
            </div>

            <div
                v-if="!equilibre || etats.non_classes.length || fluxNonVentiles"
                class="grid gap-1 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
            >
                <p class="flex items-center gap-2 font-medium">
                    <TriangleAlert class="size-4" />Contrôles
                </p>
                <p v-if="!equilibre">
                    Actif ({{ formatMontant(totalActif) }}) et passif ({{
                        formatMontant(totalPassif)
                    }}) ne sont pas égaux.
                </p>
                <p v-if="fluxNonVentiles">
                    Flux de trésorerie non ventilés :
                    {{ formatMontant(fluxNonVentiles) }}.
                </p>
                <p v-for="c in etats.non_classes" :key="c.numero">
                    Compte {{ c.numero }} {{ c.libelle }} non classé (solde
                    {{ formatMontant(c.solde) }}).
                </p>
            </div>

            <table class="w-full text-sm tabular-nums print:text-[9pt]">
                <thead class="border-b text-muted-foreground">
                    <tr>
                        <th class="w-10 p-1.5 text-left font-medium">Réf.</th>
                        <th class="p-1.5 text-left font-medium">Libellé</th>
                        <template v-if="onglet === 'actif'">
                            <th
                                class="hidden p-1.5 text-right font-medium md:table-cell print:table-cell"
                            >
                                Brut
                            </th>
                            <th
                                class="hidden p-1.5 text-right font-medium md:table-cell print:table-cell"
                            >
                                Amort./Dépréc.
                            </th>
                        </template>
                        <th class="p-1.5 text-right font-medium">
                            {{ onglet === 'actif' ? 'Net N' : 'N' }}
                        </th>
                        <th
                            v-if="exercicePrecedent"
                            class="p-1.5 text-right font-medium"
                        >
                            N-1
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="l in lignes"
                        :key="l.ref"
                        :class="
                            cn(
                                'border-b border-border/50',
                                l.total && 'bg-muted/50 font-semibold',
                            )
                        "
                    >
                        <td class="p-1.5 font-mono text-xs">{{ l.ref }}</td>
                        <td class="p-1.5">{{ l.libelle }}</td>
                        <template v-if="onglet === 'actif'">
                            <td
                                class="hidden p-1.5 text-right md:table-cell print:table-cell"
                            >
                                {{ m(l.brut) }}
                            </td>
                            <td
                                class="hidden p-1.5 text-right md:table-cell print:table-cell"
                            >
                                {{ m(l.amort) }}
                            </td>
                        </template>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.net) }}
                        </td>
                        <td
                            v-if="exercicePrecedent"
                            class="p-1.5 text-right whitespace-nowrap text-muted-foreground"
                        >
                            {{ m(l.net_n1) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <p class="text-xs text-muted-foreground print:hidden">
                Système normal{{
                    referentiel === 'sycebnl'
                        ? ' (références de postes indicatives)'
                        : ''
                }}. Le résultat en cours est porté en CJ tant que l'exercice
                n'est pas clôturé. Table de passage à faire valider par un
                expert-comptable. Flux de trésorerie par la méthode indirecte,
                sur l'exercice jusqu'à la date d'arrêté.
            </p>
        </template>
    </div>
</template>
