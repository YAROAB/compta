<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Lock, Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { useFiltres } from '@/composables/useFiltres';
import { aujourdhui } from '@/lib/format';
import { cn } from '@/lib/utils';
import { create, index as ecritures } from '@/routes/ecritures';
import { index } from '@/routes/journaux-saisie';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Journaux de saisie', href: index() }],
    },
});

type Periode = {
    /** aaaa-mm */
    mois: string;
    debut: string;
    fin: string;
    verrouillee: boolean;
};

type Journal = {
    id: number;
    code: string;
    libelle: string;
    type: string;
    actif: boolean;
    mois: Record<string, { total: number; brouillard: number }>;
};

const props = defineProps<{
    exercices: Option[];
    exercice: number | null;
    periodes: Periode[];
    journaux: Journal[];
    peutSaisir: boolean;
}>();

const { appliquer } = useFiltres(index().url);

const nomMois = new Intl.DateTimeFormat('fr-FR', {
    month: 'short',
    timeZone: 'UTC',
});
const nomComplet = new Intl.DateTimeFormat('fr-FR', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});
const date = (p: Periode) => new Date(`${p.debut}T00:00:00Z`);

const moisCourant = aujourdhui().slice(0, 7);

/** Liste des écritures du journal pour ce mois. */
function ouvrir(journal: Journal, periode: Periode) {
    return ecritures({
        query: {
            exercice: props.exercice ?? undefined,
            journal: journal.id,
            mois: periode.mois,
        },
    });
}

/** Nouvelle écriture dans ce journal, datée dans le mois choisi. */
function saisir(journal: Journal, periode: Periode) {
    const jour = aujourdhui();

    return create({
        query: {
            journal: journal.id,
            date:
                jour >= periode.debut && jour <= periode.fin
                    ? jour
                    : periode.debut,
        },
    });
}

function total(periode: Periode) {
    return props.journaux.reduce(
        (somme, j) => somme + (j.mois[periode.mois]?.total ?? 0),
        0,
    );
}
</script>

<template>
    <Head title="Journaux de saisie" />

    <div class="mx-auto grid w-full max-w-6xl gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                aide="journaux-saisie"
                title="Journaux de saisie"
                description="Choisissez un journal et un mois pour consulter ou saisir ses écritures."
            />
            <NativeSelect
                v-if="exercices.length"
                aria-label="Exercice"
                class="w-40"
                :model-value="exercice ? String(exercice) : ''"
                :options="exercices"
                @update:model-value="(v) => appliquer({ exercice: v })"
            />
        </div>

        <p
            v-if="!exercice"
            class="rounded-xl border p-6 text-center text-sm text-muted-foreground"
        >
            Créez d'abord un exercice pour commencer la saisie.
        </p>

        <div v-else class="overflow-x-auto rounded-xl border">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-muted/50 text-xs text-muted-foreground">
                        <th
                            class="sticky left-0 z-10 bg-muted px-3 py-2 text-left font-medium"
                        >
                            Journal
                        </th>
                        <th
                            v-for="p in periodes"
                            :key="p.mois"
                            :title="nomComplet.format(date(p))"
                            :class="
                                cn(
                                    'min-w-14 px-1 py-2 text-center font-medium capitalize',
                                    p.mois === moisCourant && 'text-foreground',
                                )
                            "
                        >
                            <span
                                class="inline-flex items-center justify-center gap-1"
                            >
                                {{ nomMois.format(date(p)).replace('.', '') }}
                                <Lock
                                    v-if="p.verrouillee"
                                    class="size-3"
                                    aria-label="Mois verrouillé"
                                />
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="j in journaux" :key="j.id" class="border-t">
                        <th
                            scope="row"
                            class="sticky left-0 z-10 bg-background px-3 py-2 text-left font-normal"
                        >
                            <span class="font-mono font-medium">
                                {{ j.code }}
                            </span>
                            <span class="ml-2 max-sm:hidden">
                                {{ j.libelle }}
                            </span>
                            <span
                                v-if="!j.actif"
                                class="ml-2 text-xs text-muted-foreground"
                            >
                                (désactivé)
                            </span>
                        </th>
                        <td
                            v-for="p in periodes"
                            :key="p.mois"
                            :class="
                                cn(
                                    'p-1 text-center',
                                    p.mois === moisCourant && 'bg-muted/40',
                                )
                            "
                        >
                            <Link
                                v-if="j.mois[p.mois]"
                                :href="ouvrir(j, p)"
                                :title="`${j.code} · ${nomComplet.format(date(p))} : ${j.mois[p.mois].total} écriture(s)${j.mois[p.mois].brouillard ? `, dont ${j.mois[p.mois].brouillard} au brouillard` : ''}`"
                                class="relative flex h-9 items-center justify-center rounded-lg bg-secondary font-medium tabular-nums hover:bg-primary hover:text-primary-foreground"
                            >
                                {{ j.mois[p.mois].total }}
                                <span
                                    v-if="j.mois[p.mois].brouillard"
                                    class="absolute top-1 right-1 size-2 rounded-full bg-amber-500"
                                />
                            </Link>
                            <Link
                                v-else-if="
                                    peutSaisir && j.actif && !p.verrouillee
                                "
                                :href="saisir(j, p)"
                                :title="`Saisir dans ${j.code} · ${nomComplet.format(date(p))}`"
                                class="group flex h-9 items-center justify-center rounded-lg text-muted-foreground/40 hover:bg-accent hover:text-foreground"
                            >
                                <Plus
                                    class="size-4 opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100"
                                />
                                <span class="group-hover:hidden">·</span>
                            </Link>
                            <span
                                v-else
                                class="flex h-9 items-center justify-center text-muted-foreground/40"
                            >
                                ·
                            </span>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t text-xs text-muted-foreground">
                        <th
                            scope="row"
                            class="sticky left-0 z-10 bg-background px-3 py-2 text-left font-medium"
                        >
                            Total
                        </th>
                        <td
                            v-for="p in periodes"
                            :key="p.mois"
                            class="px-1 py-2 text-center tabular-nums"
                        >
                            {{ total(p) || '' }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <p
            v-if="exercice"
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span>Le chiffre est le nombre d'écritures du mois.</span>
            <span class="inline-flex items-center gap-1">
                <span class="size-2 rounded-full bg-amber-500" />
                Brouillard à valider
            </span>
            <span class="inline-flex items-center gap-1">
                <Lock class="size-3" />Mois verrouillé
            </span>
            <span v-if="peutSaisir">
                Une case vide ouvre une nouvelle écriture.
            </span>
        </p>
    </div>
</template>
