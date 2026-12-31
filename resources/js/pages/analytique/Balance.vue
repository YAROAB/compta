<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FiltrePeriode from '@/components/FiltrePeriode.vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { balanceAnalytique, grandLivre, grandLivreAnalytique } from '@/routes';
import { index as plansAnalytiques } from '@/routes/plans-analytiques';
import type { ExerciceOption, FiltresPeriode, Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Balance analytique', href: balanceAnalytique() },
        ],
    },
});

type Compte = {
    compte_id: number;
    numero: string;
    libelle: string;
    debit: number;
    credit: number;
};

type Bloc = { comptes: Compte[]; debit: number; credit: number };
type Section = Bloc & { id: number; code: string; intitule: string };

const props = defineProps<{
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    query: Record<string, string>;
    plans: Option[];
    plan: { id: number; code: string; intitule: string } | null;
    etat: {
        sections: Section[];
        non_ventile: Bloc | null;
        debit: number;
        credit: number;
    } | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const { appliquer } = useFiltres(balanceAnalytique().url);

const m = (v: number) => (v ? formatMontant(v) : '');

/** Produits moins charges : positif, la section dégage un excédent. */
const resultat = (b: { debit: number; credit: number }) => b.credit - b.debit;
const signe = (v: number) =>
    v === 0 ? '0' : `${v > 0 ? '+' : '−'} ${formatMontant(Math.abs(v))}`;

const lienSection = (id: number) =>
    grandLivreAnalytique({ query: { ...props.query, section: id } });
const lienCompte = (id: number) =>
    grandLivre({ query: { ...props.query, compte: id } });

const vide = computed(
    () =>
        !props.etat ||
        (props.etat.sections.length === 0 && props.etat.non_ventile === null),
);
</script>

<template>
    <Head title="Balance analytique" />

    <div class="mx-auto grid w-full max-w-5xl gap-4 p-4">
        <Heading
            aide="balance-analytique"
            :title="
                plan
                    ? `Balance analytique · ${plan.intitule}`
                    : 'Balance analytique'
            "
            :description="
                filtres
                    ? `${organisation?.nom} · du ${formatDate(filtres.du)} au ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire (brouillard inclus)' : ''}`
                    : 'Aucun exercice'
            "
        />

        <p
            v-if="!plan"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Créez d'abord un plan analytique et ses sections dans
            <Link :href="plansAnalytiques()" class="underline"
                >Structure › Plans analytiques</Link
            >. Vous pourrez ensuite ventiler vos charges et vos produits à la
            saisie.
        </p>

        <template v-else-if="filtres">
            <div v-if="plans.length > 1" class="print:hidden">
                <NativeSelect
                    :model-value="String(plan.id)"
                    :options="plans"
                    aria-label="Plan analytique"
                    @update:model-value="
                        (v) => appliquer({ ...query, plan: v })
                    "
                />
            </div>
            <FiltrePeriode
                :url="balanceAnalytique().url"
                :exercices="exercices"
                :filtres="filtres"
                :extra="{ plan: plan.id }"
            />

            <p
                v-if="vide"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Aucune charge ni aucun produit sur cette période.
            </p>

            <template v-else-if="etat">
                <!-- Mobile : une carte par section. -->
                <section
                    v-for="s in etat.sections"
                    :key="s.id"
                    class="rounded-xl border md:hidden print:hidden"
                >
                    <Link
                        :href="lienSection(s.id)"
                        class="flex items-baseline justify-between gap-2 border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                    >
                        <span class="truncate">
                            {{ s.code }} · {{ s.intitule }}
                        </span>
                        <span class="shrink-0 tabular-nums">
                            {{ signe(resultat(s)) }}
                        </span>
                    </Link>
                    <ul class="divide-y">
                        <li
                            v-for="c in s.comptes"
                            :key="c.compte_id"
                            class="flex items-start gap-3 px-3 py-2 text-sm"
                        >
                            <span class="w-14 shrink-0 font-mono">
                                {{ c.numero }}
                            </span>
                            <span class="min-w-0 flex-1 truncate">
                                {{ c.libelle }}
                            </span>
                            <span class="shrink-0 tabular-nums">
                                {{ formatMontant(c.debit || c.credit) }}
                                <span class="text-xs text-muted-foreground">
                                    {{ c.debit ? 'D' : 'C' }}
                                </span>
                            </span>
                        </li>
                    </ul>
                </section>
                <dl
                    class="grid grid-cols-2 gap-2 rounded-xl border p-3 text-sm md:hidden print:hidden"
                >
                    <template v-if="etat.non_ventile">
                        <dt class="text-muted-foreground">
                            Non ventilé (charges)
                        </dt>
                        <dd class="text-right tabular-nums">
                            {{ formatMontant(etat.non_ventile.debit) }}
                        </dd>
                        <dt class="text-muted-foreground">
                            Non ventilé (produits)
                        </dt>
                        <dd class="text-right tabular-nums">
                            {{ formatMontant(etat.non_ventile.credit) }}
                        </dd>
                    </template>
                    <dt class="text-muted-foreground">Total charges</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(etat.debit) }}
                    </dd>
                    <dt class="text-muted-foreground">Total produits</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(etat.credit) }}
                    </dd>
                </dl>

                <!-- Bureau et impression. -->
                <table
                    class="hidden w-full text-sm tabular-nums md:table print:table print:text-[9pt]"
                >
                    <thead class="text-muted-foreground">
                        <tr class="border-b">
                            <th class="p-1.5 text-left font-medium">
                                Section / compte
                            </th>
                            <th class="p-1.5 text-left font-medium">
                                Intitulé
                            </th>
                            <th class="p-1.5 text-right font-medium">
                                Débit (charges)
                            </th>
                            <th class="p-1.5 text-right font-medium">
                                Crédit (produits)
                            </th>
                            <th class="p-1.5 text-right font-medium">
                                Résultat
                            </th>
                        </tr>
                    </thead>
                    <tbody v-for="s in etat.sections" :key="s.id">
                        <tr class="border-b bg-muted/40 font-medium">
                            <td class="p-1.5 font-mono">
                                <Link
                                    :href="lienSection(s.id)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ s.code }}
                                </Link>
                            </td>
                            <td class="p-1.5">{{ s.intitule }}</td>
                            <td class="p-1.5 text-right">{{ m(s.debit) }}</td>
                            <td class="p-1.5 text-right">{{ m(s.credit) }}</td>
                            <td class="p-1.5 text-right">
                                {{ signe(resultat(s)) }}
                            </td>
                        </tr>
                        <tr
                            v-for="c in s.comptes"
                            :key="c.compte_id"
                            class="border-b border-border/50 hover:bg-muted/50"
                        >
                            <td class="p-1.5 pl-6 font-mono">
                                {{ c.numero }}
                            </td>
                            <td class="max-w-64 truncate p-1.5">
                                {{ c.libelle }}
                            </td>
                            <td class="p-1.5 text-right">{{ m(c.debit) }}</td>
                            <td class="p-1.5 text-right">{{ m(c.credit) }}</td>
                            <td></td>
                        </tr>
                    </tbody>
                    <tbody v-if="etat.non_ventile">
                        <tr
                            class="border-b bg-amber-50 font-medium dark:bg-amber-950/40"
                        >
                            <td class="p-1.5" colspan="2">
                                Non ventilé sur ce plan
                            </td>
                            <td class="p-1.5 text-right">
                                {{ m(etat.non_ventile.debit) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ m(etat.non_ventile.credit) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ signe(resultat(etat.non_ventile)) }}
                            </td>
                        </tr>
                        <tr
                            v-for="c in etat.non_ventile.comptes"
                            :key="c.compte_id"
                            class="border-b border-border/50 hover:bg-muted/50"
                        >
                            <td class="p-1.5 pl-6 font-mono">
                                <Link :href="lienCompte(c.compte_id)">
                                    {{ c.numero }}
                                </Link>
                            </td>
                            <td class="max-w-64 truncate p-1.5">
                                {{ c.libelle }}
                            </td>
                            <td class="p-1.5 text-right">{{ m(c.debit) }}</td>
                            <td class="p-1.5 text-right">{{ m(c.credit) }}</td>
                            <td></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 font-semibold">
                            <td class="p-1.5" colspan="2">Total général</td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(etat.debit) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(etat.credit) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ signe(resultat(etat)) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>

                <p class="text-xs text-muted-foreground print:hidden">
                    Cliquez sur une section pour voir ses mouvements. Une ligne
                    non ventilée se ventile depuis la fiche de son écriture,
                    même après validation.
                </p>
            </template>
        </template>
    </div>
</template>
