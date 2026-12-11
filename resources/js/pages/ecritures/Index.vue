<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Plus, Repeat, ScanText, Search, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import BoutonsExport from '@/components/BoutonsExport.vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import {
    aujourdhui,
    formatDate,
    formatMois,
    formatMontant,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { create, index, show } from '@/routes/ecritures';
import { journal as exporterJournal } from '@/routes/exports';
import { index as modeles } from '@/routes/modeles-ecriture';
import { create as createPiece } from '@/routes/pieces';
import type { Option, Pagine } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Écritures', href: index() }],
    },
});

type Ligne = {
    id: number;
    numero: string | null;
    journal: string;
    date: string;
    reference: string | null;
    libelle: string;
    montant: string;
    statut: 'brouillard' | 'validee';
};

/** Journal de l'exercice filtré ; brouillard inclus seulement s'il est affiché. */
function lienJournal(format: 'xlsx' | 'pdf'): string {
    return exporterJournal(format, {
        query: {
            ...(props.filtres.exercice
                ? { exercice: props.filtres.exercice }
                : {}),
            ...(props.filtres.journal
                ? { journal: props.filtres.journal }
                : {}),
            ...(props.filtres.statut === 'validee' ? {} : { brouillard: 1 }),
        },
    }).url;
}

type Filtres = {
    exercice: number | null;
    journal: number | null;
    statut: string | null;
    /** Mois ouvert depuis les journaux de saisie : aaaa-mm. */
    mois: string | null;
    q: string;
};

const props = defineProps<{
    ecritures: Pagine<Ligne>;
    exercices: Option[];
    journaux: Option[];
    statuts: Option[];
    filtres: Filtres;
    nombreBrouillard: number;
    peutSaisir: boolean;
}>();

const recherche = ref(props.filtres.q);
const { appliquer, appliquerPlusTard } = useFiltres(index().url);

watch(recherche, (q) => appliquerPlusTard({ ...props.filtres, q }));

/** La saisie reprend le journal et le mois affichés. */
function requeteSaisie() {
    const jour = aujourdhui();
    const mois = props.filtres.mois;

    return {
        ...(props.filtres.journal ? { journal: props.filtres.journal } : {}),
        ...(mois ? { date: jour.startsWith(mois) ? jour : `${mois}-01` } : {}),
    };
}

function filtrer(champ: keyof Filtres, valeur: string | null) {
    appliquer({ ...props.filtres, q: recherche.value, [champ]: valeur });
}
</script>

<template>
    <Head title="Écritures" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="ecritures"
                title="Écritures"
                description="Saisie, brouillard et validation des pièces comptables."
            />
            <div
                v-if="peutSaisir"
                class="flex shrink-0 flex-col gap-2 sm:flex-row"
            >
                <Button as-child size="sm" variant="outline">
                    <Link :href="modeles()"><Repeat />Modèles</Link>
                </Button>
                <Button as-child size="sm" variant="outline">
                    <Link :href="createPiece()">
                        <ScanText />Depuis une pièce
                    </Link>
                </Button>
                <Button as-child size="sm">
                    <Link :href="create({ query: requeteSaisie() })">
                        <Plus />Saisir
                    </Link>
                </Button>
            </div>
        </div>

        <button
            v-if="nombreBrouillard > 0 && filtres.statut !== 'brouillard'"
            type="button"
            class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-left text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
            @click="filtrer('statut', 'brouillard')"
        >
            {{ nombreBrouillard }} écriture(s) au brouillard attendent votre
            validation.
        </button>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <NativeSelect
                aria-label="Exercice"
                :model-value="filtres.exercice ? String(filtres.exercice) : ''"
                :options="exercices"
                @update:model-value="(v) => filtrer('exercice', v)"
            />
            <NativeSelect
                aria-label="Journal"
                :model-value="filtres.journal ? String(filtres.journal) : ''"
                :options="journaux"
                placeholder="Tous les journaux"
                @update:model-value="(v) => filtrer('journal', v)"
            />
            <div class="relative col-span-2 sm:col-span-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="recherche"
                    type="search"
                    placeholder="Libellé ou référence"
                    class="pl-9"
                />
            </div>
        </div>

        <div v-if="filtres.mois">
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-full bg-secondary px-3 py-1 text-sm capitalize hover:bg-accent"
                :aria-label="`Retirer le filtre ${formatMois(`${filtres.mois}-01`)}`"
                @click="filtrer('mois', null)"
            >
                {{ formatMois(`${filtres.mois}-01`) }}<X class="size-3.5" />
            </button>
        </div>

        <div
            v-if="filtres.exercice"
            class="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
        >
            <span>
                {{
                    filtres.journal ? 'Journal sélectionné' : 'Journal général'
                }}
                de l'exercice{{
                    filtres.statut === 'validee'
                        ? ' (écritures validées)'
                        : ', brouillard inclus'
                }}
            </span>
            <BoutonsExport
                :excel="lienJournal('xlsx')"
                :pdf="lienJournal('pdf')"
            />
        </div>

        <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
            <button
                v-for="s in [{ value: null, label: 'Toutes' }, ...statuts]"
                :key="s.value ?? 'toutes'"
                type="button"
                :class="
                    cn(
                        'shrink-0 rounded-full border px-3 py-1 text-sm',
                        s.value === filtres.statut
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted',
                    )
                "
                @click="filtrer('statut', s.value)"
            >
                {{ s.label }}
            </button>
        </nav>

        <p
            v-if="exercices.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Créez d'abord un exercice pour saisir des écritures.
        </p>
        <p
            v-else-if="ecritures.data.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucune écriture ne correspond à ces filtres.
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="e in ecritures.data" :key="e.id">
                <Link
                    :href="show(e.id)"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <div class="w-14 shrink-0 text-center">
                        <p class="font-mono text-sm font-medium">
                            {{ e.journal }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDate(e.date).slice(0, 5) }}
                        </p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ e.libelle }}</p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ e.numero ?? 'Brouillard'
                            }}{{ e.reference ? ` · ${e.reference}` : '' }}
                        </p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="font-medium tabular-nums">
                            {{ formatMontant(e.montant) }}
                        </p>
                        <Badge
                            v-if="e.statut === 'brouillard'"
                            variant="outline"
                            class="border-amber-400 text-amber-700 dark:text-amber-300"
                        >
                            Brouillard
                        </Badge>
                    </div>
                    <ChevronRight
                        class="hidden size-4 text-muted-foreground sm:block"
                    />
                </Link>
            </li>
        </ul>

        <Pagination :page="ecritures" />
    </div>
</template>
