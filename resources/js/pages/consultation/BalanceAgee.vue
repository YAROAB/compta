<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Mail, Printer } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/balance-agee';
import { show as relance } from '@/routes/relances';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Balance âgée', href: index() }],
    },
});

type LigneTiers = {
    tiers_id: number | null;
    code: string | null;
    nom: string;
    telephone: string | null;
    email: string | null;
    total: number;
    tranches: number[];
    plus_ancien: number;
};

const props = defineProps<{
    filtres: { nature: 'clients' | 'fournisseurs'; arrete: string };
    tranches: string[];
    tiers: LigneTiers[];
    totaux: { total: number; tranches: number[] };
}>();

const { appliquer } = useFiltres(index().url);

function filtrer(changement: Record<string, string | null>) {
    appliquer({ ...props.filtres, ...changement });
}

const natures = [
    { value: 'clients', label: 'Clients (créances)' },
    { value: 'fournisseurs', label: 'Fournisseurs (dettes)' },
];

const clients = computed(() => props.filtres.nature === 'clients');

/** Part (en %) de chaque tranche dans le total, pour la barre de synthèse. */
const parts = computed(() =>
    props.totaux.tranches.map((m) =>
        props.totaux.total > 0
            ? Math.max(0, Math.round((m / props.totaux.total) * 100))
            : 0,
    ),
);

const imprimer = () => window.print();

const couleurs = [
    'bg-emerald-500',
    'bg-lime-500',
    'bg-amber-500',
    'bg-orange-500',
    'bg-red-600',
];
</script>

<template>
    <Head title="Balance âgée" />

    <div class="mx-auto grid w-full max-w-5xl gap-4 p-4">
        <div class="flex items-start justify-between gap-2">
            <Heading
                aide="balance-agee"
                title="Balance âgée"
                :description="`${clients ? 'Créances clients' : 'Dettes fournisseurs'} non lettrées au ${formatDate(filtres.arrete)}, par ancienneté depuis la date de la pièce.`"
            />
            <Button
                variant="outline"
                size="sm"
                class="shrink-0 print:hidden"
                @click="imprimer"
            >
                <Printer /> Imprimer
            </Button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 print:hidden">
            <NativeSelect
                aria-label="Nature"
                :model-value="filtres.nature"
                :options="natures"
                @update:model-value="(v) => filtrer({ nature: v })"
            />
            <Input
                type="date"
                aria-label="Date d'arrêté"
                :model-value="filtres.arrete"
                @update:model-value="(v) => v && filtrer({ arrete: String(v) })"
            />
        </div>

        <p
            v-if="tiers.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucun solde ouvert à cette date : tout est réglé ou lettré.
        </p>

        <template v-else>
            <section class="grid gap-2 rounded-xl border p-3">
                <div class="flex items-baseline justify-between">
                    <h2 class="font-medium">
                        {{ clients ? 'Total à recevoir' : 'Total à payer' }}
                    </h2>
                    <span class="text-lg font-semibold tabular-nums">
                        {{ formatMontant(totaux.total) }}
                    </span>
                </div>
                <div class="flex h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        v-for="(p, i) in parts"
                        :key="i"
                        :class="couleurs[i]"
                        :style="{ width: `${p}%` }"
                    />
                </div>
                <div
                    class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-5"
                >
                    <div
                        v-for="(libelle, i) in tranches"
                        :key="libelle"
                        class="flex items-center justify-between gap-2 sm:grid"
                    >
                        <span
                            class="flex items-center gap-1.5 text-muted-foreground"
                        >
                            <span
                                :class="cn('size-2 rounded-full', couleurs[i])"
                            />
                            {{ libelle }}
                        </span>
                        <span class="tabular-nums">
                            {{ formatMontant(totaux.tranches[i]) }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- Mobile : une carte par tiers. -->
            <ul class="divide-y rounded-xl border md:hidden print:hidden">
                <li
                    v-for="t in tiers"
                    :key="t.tiers_id ?? 0"
                    class="grid gap-1 p-3"
                >
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="min-w-0 truncate font-medium">
                            {{ t.nom }}
                            <span
                                v-if="t.code"
                                class="font-mono text-xs text-muted-foreground"
                                >{{ t.code }}</span
                            >
                        </p>
                        <span class="shrink-0 font-semibold tabular-nums">
                            {{ formatMontant(t.total) }}
                        </span>
                    </div>
                    <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-xs">
                        <template v-for="(m, i) in t.tranches" :key="i">
                            <span
                                v-if="m !== 0"
                                :class="
                                    cn(
                                        'tabular-nums',
                                        i >= 3 && 'text-destructive',
                                    )
                                "
                            >
                                {{ tranches[i] }} : {{ formatMontant(m) }}
                            </span>
                        </template>
                    </div>
                    <div
                        v-if="clients && t.tiers_id && t.total > 0"
                        class="flex justify-end"
                    >
                        <Button variant="outline" size="sm" as-child>
                            <Link
                                :href="
                                    relance(t.tiers_id, {
                                        query: { arrete: filtres.arrete },
                                    })
                                "
                            >
                                <Mail /> Relancer
                            </Link>
                        </Button>
                    </div>
                </li>
            </ul>

            <!-- Écran large et impression : tableau. -->
            <div
                class="hidden overflow-x-auto rounded-xl border md:block print:block"
            >
                <table class="w-full text-sm tabular-nums print:text-[9pt]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="p-2 text-left font-medium">Tiers</th>
                            <th
                                v-for="libelle in tranches"
                                :key="libelle"
                                class="p-2 text-right font-medium"
                            >
                                {{ libelle }}
                            </th>
                            <th class="p-2 text-right font-medium">Total</th>
                            <th v-if="clients" class="print:hidden" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="t in tiers"
                            :key="t.tiers_id ?? 0"
                            class="border-b border-border/50"
                        >
                            <td class="p-2">
                                <span
                                    v-if="t.code"
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ t.code }}</span
                                >
                                {{ t.nom }}
                            </td>
                            <td
                                v-for="(m, i) in t.tranches"
                                :key="i"
                                :class="
                                    cn(
                                        'p-2 text-right',
                                        i >= 3 && m > 0 && 'text-destructive',
                                    )
                                "
                            >
                                {{ m === 0 ? '' : formatMontant(m) }}
                            </td>
                            <td class="p-2 text-right font-semibold">
                                {{ formatMontant(t.total) }}
                            </td>
                            <td
                                v-if="clients"
                                class="p-1 text-right print:hidden"
                            >
                                <Button
                                    v-if="t.tiers_id && t.total > 0"
                                    variant="ghost"
                                    size="sm"
                                    as-child
                                >
                                    <Link
                                        :href="
                                            relance(t.tiers_id, {
                                                query: {
                                                    arrete: filtres.arrete,
                                                },
                                            })
                                        "
                                        :aria-label="`Relancer ${t.nom}`"
                                    >
                                        <Mail />
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <td class="p-2">Total</td>
                            <td
                                v-for="(m, i) in totaux.tranches"
                                :key="i"
                                class="p-2 text-right"
                            >
                                {{ formatMontant(m) }}
                            </td>
                            <td class="p-2 text-right">
                                {{ formatMontant(totaux.total) }}
                            </td>
                            <td v-if="clients" class="print:hidden" />
                        </tr>
                    </tfoot>
                </table>
            </div>

            <p class="text-xs text-muted-foreground print:hidden">
                Les règlements non lettrés s'imputent d'abord sur les pièces les
                plus anciennes. Un montant négatif signale une avance ou un
                trop-perçu. Lettrez les comptes pour une balance exacte.
            </p>
        </template>
    </div>
</template>
