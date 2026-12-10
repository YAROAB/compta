<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CompteSelect from '@/components/CompteSelect.vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { grandLivre } from '@/routes';
import { show } from '@/routes/ecritures';
import { grandLivre as exporterGrandLivre } from '@/routes/exports';
import { exportMethod } from '@/routes/grand-livre';
import { index as lettrage } from '@/routes/lettrage';
import type { CompteCompact, ExerciceOption, FiltresPeriode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Grand livre', href: grandLivre() }],
    },
});

type Ligne = {
    id: number;
    ecriture_id: number;
    date: string;
    journal: string;
    numero: string | null;
    reference: string | null;
    libelle: string;
    tiers: string | null;
    debit: number;
    credit: number;
    solde: number;
    lettrage: string | null;
};

const props = defineProps<{
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    query: Record<string, string>;
    comptes: CompteCompact[];
    compte: {
        id: number;
        numero: string;
        libelle: string;
        lettrable: boolean;
    } | null;
    releve: {
        ouverture: number;
        lignes: Ligne[];
        debit: number;
        credit: number;
        solde: number;
        tronque: boolean;
    } | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const { appliquer } = useFiltres(grandLivre().url);

function choisirCompte(id: number | null) {
    if (id) {
        appliquer({ ...props.query, compte: id });
    }
}

const m = (v: number) => (v ? formatMontant(v) : '');
const s = (v: number) =>
    v === 0 ? '0' : `${formatMontant(Math.abs(v))} ${v > 0 ? 'D' : 'C'}`;
</script>

<template>
    <Head title="Grand livre" />

    <div class="mx-auto grid w-full max-w-6xl gap-4 p-4">
        <Heading
            aide="grand-livre"
            :title="compte ? `Grand livre · ${compte.numero}` : 'Grand livre'"
            :description="
                filtres
                    ? `${compte ? compte.libelle + ' · ' : ''}${organisation?.nom} · du ${formatDate(filtres.du)} au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire' : ''}`
                    : 'Aucun exercice'
            "
        />

        <template v-if="filtres">
            <div class="print:hidden">
                <CompteSelect
                    :model-value="compte?.id ?? null"
                    :comptes="comptes"
                    @update:model-value="choisirCompte"
                />
            </div>
            <FiltrePeriode
                :url="grandLivre().url"
                :exercices="exercices"
                :filtres="filtres"
                :extra="{ compte: compte?.id ?? null }"
                :export="exportMethod({ query }).url"
                :exports="{
                    excel: exporterGrandLivre('xlsx', { query }).url,
                    pdf: exporterGrandLivre('pdf', { query }).url,
                }"
            />
            <p class="-mt-2 text-xs text-muted-foreground print:hidden">
                Les exports contiennent le grand livre de tous les comptes
                mouvementés.
                <template v-if="compte">
                    Seulement le {{ compte.numero }} :
                    <a
                        :href="
                            exportMethod({
                                query: { ...query, compte: compte.id },
                            }).url
                        "
                        class="underline"
                        >CSV</a
                    >,
                    <a
                        :href="
                            exporterGrandLivre('xlsx', {
                                query: { ...query, compte: compte.id },
                            }).url
                        "
                        class="underline"
                        >Excel</a
                    >,
                    <a
                        :href="
                            exporterGrandLivre('pdf', {
                                query: { ...query, compte: compte.id },
                            }).url
                        "
                        class="underline"
                        >PDF</a
                    >.
                </template>
                <template v-if="compte?.lettrable">
                    ·
                    <Link
                        :href="lettrage({ query: { compte: compte.id } })"
                        class="underline"
                    >
                        Lettrer ce compte
                    </Link>
                </template>
            </p>
        </template>

        <p
            v-if="!releve"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Choisissez un compte pour afficher ses mouvements.
        </p>

        <template v-else>
            <p
                v-if="releve.tronque"
                class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
            >
                Seules les 2 000 premières lignes s'affichent : réduisez la
                période ou exportez le CSV.
            </p>

            <!-- Mobile -->
            <ul class="divide-y rounded-xl border md:hidden print:hidden">
                <li class="flex justify-between bg-muted/50 p-3 text-sm">
                    <span>Solde à nouveau</span>
                    <span class="font-medium tabular-nums">
                        {{ s(releve.ouverture) }}
                    </span>
                </li>
                <li v-for="l in releve.lignes" :key="l.id">
                    <Link :href="show(l.ecriture_id)" class="grid gap-0.5 p-3">
                        <span class="flex justify-between gap-2 text-sm">
                            <span class="text-muted-foreground">
                                {{ formatDate(l.date) }} ·
                                {{ l.numero ?? `${l.journal} brouillard` }}
                            </span>
                            <span
                                v-if="l.lettrage"
                                class="rounded bg-muted px-1 font-mono text-xs"
                            >
                                {{ l.lettrage }}
                            </span>
                        </span>
                        <span class="truncate">
                            {{ l.libelle }}{{ l.tiers ? ` · ${l.tiers}` : '' }}
                        </span>
                        <span class="flex justify-between text-sm tabular-nums">
                            <span>
                                {{
                                    l.debit
                                        ? `D ${formatMontant(l.debit)}`
                                        : `C ${formatMontant(l.credit)}`
                                }}
                            </span>
                            <span class="text-muted-foreground">
                                Solde {{ s(l.solde) }}
                            </span>
                        </span>
                    </Link>
                </li>
                <li class="flex justify-between p-3 font-medium">
                    <span>Solde final</span>
                    <span class="tabular-nums">{{ s(releve.solde) }}</span>
                </li>
            </ul>

            <!-- Bureau et impression -->
            <table
                class="hidden w-full text-sm tabular-nums md:table print:table print:text-[9pt]"
            >
                <thead class="border-b text-left text-muted-foreground">
                    <tr>
                        <th class="p-1.5 font-medium">Date</th>
                        <th class="p-1.5 font-medium">N°</th>
                        <th class="p-1.5 font-medium">Pièce</th>
                        <th class="p-1.5 font-medium">Libellé</th>
                        <th class="p-1.5 text-right font-medium">Débit</th>
                        <th class="p-1.5 text-right font-medium">Crédit</th>
                        <th class="p-1.5 text-right font-medium">Solde</th>
                        <th class="p-1.5 font-medium">Let.</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b bg-muted/40">
                        <td class="p-1.5" colspan="6">Solde à nouveau</td>
                        <td class="p-1.5 text-right">
                            {{ s(releve.ouverture) }}
                        </td>
                        <td></td>
                    </tr>
                    <tr
                        v-for="l in releve.lignes"
                        :key="l.id"
                        class="border-b border-border/50 hover:bg-muted/50"
                    >
                        <td class="p-1.5 whitespace-nowrap">
                            {{ formatDate(l.date) }}
                        </td>
                        <td class="p-1.5 whitespace-nowrap">
                            <Link :href="show(l.ecriture_id)" class="underline">
                                {{ l.numero ?? `${l.journal} brouillard` }}
                            </Link>
                        </td>
                        <td class="p-1.5">{{ l.reference }}</td>
                        <td class="max-w-72 truncate p-1.5">
                            {{ l.libelle }}{{ l.tiers ? ` · ${l.tiers}` : '' }}
                        </td>
                        <td class="p-1.5 text-right">{{ m(l.debit) }}</td>
                        <td class="p-1.5 text-right">{{ m(l.credit) }}</td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ s(l.solde) }}
                        </td>
                        <td class="p-1.5 font-mono">{{ l.lettrage }}</td>
                    </tr>
                </tbody>
                <tfoot class="border-t-2 font-semibold">
                    <tr>
                        <td class="p-1.5" colspan="4">Totaux et solde final</td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(releve.debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(releve.credit) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ s(releve.solde) }}
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </template>
    </div>
</template>
