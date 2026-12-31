<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { balanceAnalytique, grandLivreAnalytique } from '@/routes';
import { show } from '@/routes/ecritures';
import type { ExerciceOption, FiltresPeriode, Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Balance analytique', href: balanceAnalytique() },
            { title: 'Grand livre analytique', href: grandLivreAnalytique() },
        ],
    },
});

type Ligne = {
    id: number;
    ecriture_id: number;
    date: string;
    journal: string;
    numero: string | null;
    reference: string | null;
    compte: string;
    libelle: string;
    debit: number;
    credit: number;
};

const props = defineProps<{
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    query: Record<string, string>;
    sections: Option[];
    section: {
        id: number;
        code: string;
        intitule: string;
        plan: string;
    } | null;
    releve: {
        lignes: Ligne[];
        debit: number;
        credit: number;
        tronque: boolean;
    } | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const { appliquer } = useFiltres(grandLivreAnalytique().url);

const m = (v: number) => (v ? formatMontant(v) : '');
</script>

<template>
    <Head title="Grand livre analytique" />

    <div class="mx-auto grid w-full max-w-5xl gap-4 p-4">
        <Heading
            aide="balance-analytique"
            :title="
                section
                    ? `Grand livre analytique · ${section.code}`
                    : 'Grand livre analytique'
            "
            :description="
                filtres && section
                    ? `${section.intitule} (${section.plan}) · ${organisation?.nom} · du ${formatDate(filtres.du)} au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire' : ''}`
                    : 'Aucune section analytique'
            "
        />

        <template v-if="filtres && section && releve">
            <div class="print:hidden">
                <NativeSelect
                    :model-value="String(section.id)"
                    :options="sections"
                    aria-label="Section analytique"
                    @update:model-value="
                        (v) => appliquer({ ...query, section: v })
                    "
                />
            </div>
            <FiltrePeriode
                :url="grandLivreAnalytique().url"
                :exercices="exercices"
                :filtres="filtres"
                :extra="{ section: section.id }"
            />

            <p
                v-if="releve.lignes.length === 0"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Aucun mouvement ventilé sur cette section pour cette période.
            </p>

            <template v-else>
                <p
                    v-if="releve.tronque"
                    class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300"
                >
                    Seuls les {{ releve.lignes.length }} premiers mouvements
                    sont affichés : réduisez la période.
                </p>

                <!-- Mobile : une carte par mouvement. -->
                <ul class="divide-y rounded-xl border md:hidden print:hidden">
                    <li v-for="l in releve.lignes" :key="l.id">
                        <Link
                            :href="show(l.ecriture_id)"
                            class="grid gap-0.5 px-3 py-2 text-sm"
                        >
                            <span class="flex justify-between gap-2">
                                <span class="text-muted-foreground">
                                    {{ formatDate(l.date) }} · {{ l.journal }} ·
                                    <span class="font-mono">{{
                                        l.compte
                                    }}</span>
                                </span>
                                <span class="tabular-nums">
                                    {{ formatMontant(l.debit || l.credit) }}
                                    <span class="text-xs text-muted-foreground">
                                        {{ l.debit ? 'D' : 'C' }}
                                    </span>
                                </span>
                            </span>
                            <span class="truncate">{{ l.libelle }}</span>
                        </Link>
                    </li>
                </ul>

                <table
                    class="hidden w-full text-sm tabular-nums md:table print:table print:text-[9pt]"
                >
                    <thead class="text-left text-muted-foreground">
                        <tr class="border-b">
                            <th class="p-1.5 font-medium">Date</th>
                            <th class="p-1.5 font-medium">Jal</th>
                            <th class="p-1.5 font-medium">N° écriture</th>
                            <th class="p-1.5 font-medium">Compte</th>
                            <th class="p-1.5 font-medium">Libellé</th>
                            <th class="p-1.5 text-right font-medium">Débit</th>
                            <th class="p-1.5 text-right font-medium">Crédit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="l in releve.lignes"
                            :key="l.id"
                            class="border-b border-border/50 hover:bg-muted/50"
                        >
                            <td class="p-1.5">{{ formatDate(l.date) }}</td>
                            <td class="p-1.5">{{ l.journal }}</td>
                            <td class="p-1.5">
                                <Link
                                    :href="show(l.ecriture_id)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ l.numero ?? 'Brouillard' }}
                                </Link>
                            </td>
                            <td class="p-1.5 font-mono">{{ l.compte }}</td>
                            <td class="max-w-72 truncate p-1.5">
                                {{ l.libelle }}
                            </td>
                            <td class="p-1.5 text-right">{{ m(l.debit) }}</td>
                            <td class="p-1.5 text-right">{{ m(l.credit) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 font-semibold">
                            <td class="p-1.5" colspan="5">
                                Total de la section
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(releve.debit) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(releve.credit) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </template>
        </template>
    </div>
</template>
