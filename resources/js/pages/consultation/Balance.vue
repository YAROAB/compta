<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import { formatDate, formatMontant } from '@/lib/format';
import { balance, grandLivre } from '@/routes';
import { exportMethod } from '@/routes/balance';
import { balance as exporterBalance } from '@/routes/exports';
import type { ExerciceOption, FiltresPeriode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Balance', href: balance() }],
    },
});

type Ligne = {
    compte_id?: number;
    numero?: string;
    libelle?: string;
    ouverture_debit: number;
    ouverture_credit: number;
    debit: number;
    credit: number;
    solde_debit: number;
    solde_credit: number;
};

const props = defineProps<{
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    query: Record<string, string>;
    classes: { classe: number; comptes: Ligne[]; total: Ligne }[];
    total: Ligne;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const m = (v: number) => (v ? formatMontant(v) : '');

const solde = (l: Ligne) =>
    l.solde_debit
        ? { sens: 'D', montant: l.solde_debit }
        : l.solde_credit
          ? { sens: 'C', montant: l.solde_credit }
          : { sens: '', montant: 0 };

const lienCompte = (id?: number) =>
    grandLivre({ query: { ...props.query, compte: id ?? null } });
</script>

<template>
    <Head title="Balance" />

    <div class="mx-auto grid w-full max-w-6xl gap-4 p-4">
        <Heading
            aide="balance"
            title="Balance générale"
            :description="
                filtres
                    ? `${organisation?.nom} · du ${formatDate(filtres.du)} au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire (brouillard inclus)' : ''}`
                    : 'Aucun exercice'
            "
        />

        <FiltrePeriode
            v-if="filtres"
            :url="balance().url"
            :exercices="exercices"
            :filtres="filtres"
            :export="exportMethod({ query }).url"
            :exports="{
                excel: exporterBalance('xlsx', { query }).url,
                pdf: exporterBalance('pdf', { query }).url,
            }"
        />

        <p
            v-if="classes.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucune écriture validée sur cette période.
        </p>

        <template v-else>
            <!-- Mobile : une carte par classe, le solde de chaque compte. -->
            <section
                v-for="c in classes"
                :key="c.classe"
                class="rounded-xl border md:hidden print:hidden"
            >
                <h2
                    class="flex justify-between border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                >
                    <span>Classe {{ c.classe }}</span>
                    <span class="tabular-nums">
                        D {{ formatMontant(c.total.solde_debit) }} · C
                        {{ formatMontant(c.total.solde_credit) }}
                    </span>
                </h2>
                <ul class="divide-y">
                    <li v-for="l in c.comptes" :key="l.compte_id">
                        <Link
                            :href="lienCompte(l.compte_id)"
                            class="flex items-start gap-3 px-3 py-2"
                        >
                            <span class="w-16 shrink-0 font-mono text-sm">
                                {{ l.numero }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm">
                                    {{ l.libelle }}
                                </span>
                                <span
                                    class="block text-xs text-muted-foreground tabular-nums"
                                >
                                    Mouv. D {{ formatMontant(l.debit) }} · C
                                    {{ formatMontant(l.credit) }}
                                </span>
                            </span>
                            <span class="shrink-0 text-right tabular-nums">
                                {{ formatMontant(solde(l).montant) }}
                                <span class="text-xs text-muted-foreground">
                                    {{ solde(l).sens }}
                                </span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
            <dl
                class="grid grid-cols-2 gap-2 rounded-xl border p-3 text-sm md:hidden print:hidden"
            >
                <dt class="text-muted-foreground">Total mouvements</dt>
                <dd class="text-right tabular-nums">
                    {{ formatMontant(total.debit) }}
                </dd>
                <dt class="text-muted-foreground">Soldes débiteurs</dt>
                <dd class="text-right tabular-nums">
                    {{ formatMontant(total.solde_debit) }}
                </dd>
                <dt class="text-muted-foreground">Soldes créditeurs</dt>
                <dd class="text-right tabular-nums">
                    {{ formatMontant(total.solde_credit) }}
                </dd>
            </dl>

            <!-- Bureau et impression : balance à six colonnes. -->
            <table
                class="hidden w-full text-sm tabular-nums md:table print:table print:text-[9pt]"
            >
                <thead class="text-muted-foreground">
                    <tr class="border-b">
                        <th class="p-1.5 text-left font-medium" rowspan="2">
                            Compte
                        </th>
                        <th class="p-1.5 text-left font-medium" rowspan="2">
                            Libellé
                        </th>
                        <th class="p-1.5 font-medium" colspan="2">Ouverture</th>
                        <th class="p-1.5 font-medium" colspan="2">
                            Mouvements
                        </th>
                        <th class="p-1.5 font-medium" colspan="2">Soldes</th>
                    </tr>
                    <tr class="border-b">
                        <th
                            v-for="(t, i) in [
                                'Débit',
                                'Crédit',
                                'Débit',
                                'Crédit',
                                'Débit',
                                'Crédit',
                            ]"
                            :key="i"
                            class="p-1.5 text-right font-medium"
                        >
                            {{ t }}
                        </th>
                    </tr>
                </thead>
                <tbody v-for="c in classes" :key="c.classe">
                    <tr
                        v-for="l in c.comptes"
                        :key="l.compte_id"
                        class="border-b border-border/50 hover:bg-muted/50"
                    >
                        <td class="p-1.5 font-mono">
                            <Link :href="lienCompte(l.compte_id)">
                                {{ l.numero }}
                            </Link>
                        </td>
                        <td class="max-w-64 truncate p-1.5">
                            {{ l.libelle }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(l.ouverture_debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(l.ouverture_credit) }}
                        </td>
                        <td class="p-1.5 text-right">{{ m(l.debit) }}</td>
                        <td class="p-1.5 text-right">{{ m(l.credit) }}</td>
                        <td class="p-1.5 text-right">{{ m(l.solde_debit) }}</td>
                        <td class="p-1.5 text-right">
                            {{ m(l.solde_credit) }}
                        </td>
                    </tr>
                    <tr class="border-b bg-muted/40 font-medium">
                        <td class="p-1.5" colspan="2">
                            Total classe {{ c.classe }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(c.total.ouverture_debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(c.total.ouverture_credit) }}
                        </td>
                        <td class="p-1.5 text-right">{{ m(c.total.debit) }}</td>
                        <td class="p-1.5 text-right">
                            {{ m(c.total.credit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(c.total.solde_debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ m(c.total.solde_credit) }}
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 font-semibold">
                        <td class="p-1.5" colspan="2">Total général</td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.ouverture_debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.ouverture_credit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.credit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.solde_debit) }}
                        </td>
                        <td class="p-1.5 text-right">
                            {{ formatMontant(total.solde_credit) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </template>
    </div>
</template>
