<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Plus, Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { create, index, show } from '@/routes/ventes';
import type { Option, Pagine } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Factures et devis', href: index() }],
    },
});

type Ligne = {
    id: number;
    numero: string | null;
    date: string;
    client: string;
    objet: string | null;
    total_ttc: string;
    statut: 'brouillon' | 'emis' | 'transforme';
    statut_label: string;
};

type Filtres = { type: string; statut: string | null; q: string };

const props = defineProps<{
    documents: Pagine<Ligne>;
    types: Option[];
    filtres: Filtres;
    peutSaisir: boolean;
}>();

const recherche = ref(props.filtres.q);
const { appliquer, appliquerPlusTard } = useFiltres(index().url);

watch(recherche, (q) => appliquerPlusTard({ ...props.filtres, q }));

function filtrer(champ: keyof Filtres, valeur: string | null) {
    appliquer({
        ...props.filtres,
        q: recherche.value,
        ...(champ === 'type' ? { statut: null } : {}),
        [champ]: valeur,
    });
}

const couleurs: Record<Ligne['statut'], string> = {
    brouillon: 'border-amber-400 text-amber-700 dark:text-amber-300',
    emis: 'border-emerald-500 text-emerald-700 dark:text-emerald-300',
    transforme: 'border-sky-500 text-sky-700 dark:text-sky-300',
};
</script>

<template>
    <Head title="Factures et devis" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="ventes"
                title="Factures et devis"
                description="Devis, factures de vente en PDF et écriture comptable générée à l'émission."
            />
            <Button v-if="peutSaisir" as-child size="sm" class="shrink-0">
                <Link :href="create({ query: { type: filtres.type } })">
                    <Plus />{{
                        filtres.type === 'devis'
                            ? 'Nouveau devis'
                            : 'Nouvelle facture'
                    }}
                </Link>
            </Button>
        </div>

        <nav class="grid grid-cols-2 rounded-lg border p-1">
            <button
                v-for="t in [...types].reverse()"
                :key="t.value"
                type="button"
                :class="
                    cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium',
                        t.value === filtres.type
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    )
                "
                @click="filtrer('type', t.value)"
            >
                {{ t.value === 'devis' ? 'Devis' : 'Factures' }}
            </button>
        </nav>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="recherche"
                type="search"
                placeholder="Numéro, client ou objet"
                class="pl-9"
            />
        </div>

        <p
            v-if="documents.data.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            {{
                filtres.type === 'devis'
                    ? 'Aucun devis pour le moment.'
                    : 'Aucune facture pour le moment.'
            }}
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="d in documents.data" :key="d.id">
                <Link
                    :href="show(d.id)"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ d.client }}</p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ d.numero ?? 'Brouillon' }} ·
                            {{ formatDate(d.date)
                            }}{{ d.objet ? ` · ${d.objet}` : '' }}
                        </p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="font-medium tabular-nums">
                            {{ formatMontant(d.total_ttc) }}
                        </p>
                        <Badge variant="outline" :class="couleurs[d.statut]">
                            {{ d.statut_label }}
                        </Badge>
                    </div>
                    <ChevronRight
                        class="hidden size-4 text-muted-foreground sm:block"
                    />
                </Link>
            </li>
        </ul>

        <Pagination :page="documents" />
    </div>
</template>
