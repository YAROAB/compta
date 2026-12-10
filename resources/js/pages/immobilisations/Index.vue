<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Plus, Calculator, Warehouse } from '@lucide/vue';
import { computed, ref } from 'vue';
import ImmobilisationController from '@/actions/App/Http/Controllers/Comptabilite/ImmobilisationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { show as ecriture } from '@/routes/ecritures';
import { create, index, show } from '@/routes/immobilisations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Immobilisations', href: index() }],
    },
});

type Ligne = {
    id: number;
    code: string;
    libelle: string;
    compte: string;
    mode: string;
    duree: number | null;
    date_mise_en_service: string;
    valeur_origine: number;
    cumul_debut: number;
    dotation: number;
    vnc: number;
    a_comptabiliser: number;
    sortie: boolean;
};

const props = defineProps<{
    exercices: Option[];
    exercice: {
        id: number;
        libelle: string;
        date_debut: string;
        date_fin: string;
    } | null;
    lignes: Ligne[];
    totaux: {
        valeur_origine: number;
        cumul_debut: number;
        dotation: number;
        cumul_fin: number;
        vnc: number;
        a_comptabiliser: number;
    } | null;
    ecritures: {
        id: number;
        numero: string | null;
        statut: string;
        montant: number;
    }[];
    peutSaisir: boolean;
}>();

const page = usePage();
const erreurs = computed(() => page.props.errors as Record<string, string>);
const { appliquer } = useFiltres(index().url);
const enCours = ref(false);

function generer() {
    if (props.exercice) {
        router.post(
            ImmobilisationController.dotations(props.exercice.id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => (enCours.value = true),
                onFinish: () => (enCours.value = false),
            },
        );
    }
}
</script>

<template>
    <Head title="Immobilisations" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="immobilisations"
                title="Immobilisations"
                description="Registre des biens, plans d'amortissement et dotations."
            />
            <Button v-if="peutSaisir" as-child size="sm" class="shrink-0">
                <Link :href="create()"><Plus />Nouvelle</Link>
            </Button>
        </div>

        <NativeSelect
            v-if="exercices.length"
            aria-label="Exercice"
            :model-value="exercice ? String(exercice.id) : ''"
            :options="exercices"
            @update:model-value="(v) => appliquer({ exercice: v })"
        />

        <div
            v-if="totaux && lignes.length"
            class="grid grid-cols-2 gap-2 sm:grid-cols-4"
        >
            <div class="rounded-xl border p-3">
                <p class="text-xs text-muted-foreground">Valeur d'origine</p>
                <p class="font-semibold tabular-nums">
                    {{ formatMontant(totaux.valeur_origine) }}
                </p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-xs text-muted-foreground">
                    Dotation de l'exercice
                </p>
                <p class="font-semibold tabular-nums">
                    {{ formatMontant(totaux.dotation) }}
                </p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-xs text-muted-foreground">
                    Amortissements cumulés
                </p>
                <p class="font-semibold tabular-nums">
                    {{ formatMontant(totaux.cumul_fin) }}
                </p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-xs text-muted-foreground">Valeur nette</p>
                <p class="font-semibold tabular-nums">
                    {{ formatMontant(totaux.vnc) }}
                </p>
            </div>
        </div>

        <div
            v-if="exercice && peutSaisir && lignes.length"
            class="grid gap-2 rounded-xl border p-3"
        >
            <p class="text-sm">
                <template v-if="totaux && totaux.a_comptabiliser > 0">
                    Reste à comptabiliser sur {{ exercice.libelle }} :
                    <strong class="tabular-nums">
                        {{ formatMontant(totaux.a_comptabiliser) }}
                    </strong>
                </template>
                <template v-else>
                    Toutes les dotations de {{ exercice.libelle }} sont
                    comptabilisées.
                </template>
            </p>
            <ul v-if="ecritures.length" class="flex flex-wrap gap-2 text-sm">
                <li v-for="e in ecritures" :key="e.id">
                    <Link
                        :href="ecriture(e.id)"
                        class="underline underline-offset-4"
                    >
                        {{ e.numero ?? 'Brouillard' }}
                    </Link>
                    <span class="text-muted-foreground tabular-nums">
                        ({{ formatMontant(e.montant) }})
                    </span>
                </li>
            </ul>
            <Button
                v-if="totaux && totaux.a_comptabiliser > 0"
                class="w-full sm:w-auto sm:justify-self-start"
                :disabled="enCours"
                @click="generer"
            >
                <Calculator />Générer les dotations au
                {{ formatDate(exercice.date_fin) }}
            </Button>
            <InputError :message="erreurs.dotations" />
        </div>

        <div
            v-if="!lignes.length"
            class="grid justify-items-center gap-2 rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <Warehouse class="size-8" />
            <p>
                Aucune immobilisation sur cet exercice. Ajoutez vos biens
                (véhicules, matériel, bâtiments…) pour calculer leurs
                amortissements.
            </p>
        </div>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="l in lignes" :key="l.id">
                <Link
                    :href="show(l.id)"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <div class="grid min-w-0 flex-1 gap-1">
                        <p class="flex items-center gap-2 font-medium">
                            <span class="font-mono text-sm">{{ l.code }}</span>
                            <Badge v-if="l.sortie" variant="secondary">
                                Sorti
                            </Badge>
                        </p>
                        <p class="truncate text-sm">{{ l.libelle }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ l.compte }} · {{ l.mode }}
                            <template v-if="l.duree">
                                {{ l.duree }} ans
                            </template>
                            · en service le
                            {{ formatDate(l.date_mise_en_service) }}
                        </p>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            Origine {{ formatMontant(l.valeur_origine) }} ·
                            dotation {{ formatMontant(l.dotation) }} · VNC
                            {{ formatMontant(l.vnc) }}
                        </p>
                    </div>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </Link>
            </li>
        </ul>
    </div>
</template>
