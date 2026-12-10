<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Repeat } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { useFiltres } from '@/composables/useFiltres';
import {
    aujourdhui,
    formatDate,
    formatMois,
    formatMontant,
} from '@/lib/format';
import { versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import { index as modeles } from '@/routes/modeles-ecriture';
import { index } from '@/routes/tresorerie';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Prévision de trésorerie', href: index() }],
    },
});

type Flux = {
    date: string;
    libelle: string;
    origine: 'client' | 'fournisseur' | 'abonnement';
    montant: number;
    en_retard: boolean;
};

type Abonnement = {
    id: number;
    nom: string;
    periodicite: string;
    prochaine_echeance: string;
    actif: boolean;
};

const props = defineProps<{
    exercices: Option[];
    exercice: number | null;
    horizon: number;
    horizons: number[];
    prevision: {
        depart: string;
        solde_initial: number;
        comptes: { numero: string; libelle: string; solde: number }[];
        mois: {
            mois: string;
            encaissements: number;
            decaissements: number;
            solde_fin: number;
        }[];
        flux: Flux[];
    } | null;
    abonnements: Abonnement[];
    delais: { clients: number; fournisseurs: number };
}>();

const { appliquer } = useFiltres(index().url);

function filtrer(champ: 'exercice' | 'horizon', valeur: string) {
    appliquer({
        exercice: props.exercice,
        horizon: props.horizon,
        [champ]: valeur,
    });
}

const moisCourt = new Intl.DateTimeFormat('fr-FR', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const mois = (iso: string) => moisCourt.format(new Date(`${iso}T00:00:00Z`));

const origines: Record<Flux['origine'], string> = {
    client: 'Client',
    fournisseur: 'Fournisseur',
    abonnement: 'Abonnement',
};

const minimum = computed(() =>
    props.prevision
        ? Math.min(
              props.prevision.solde_initial,
              ...props.prevision.mois.map((m) => m.solde_fin),
          )
        : 0,
);

const moisSelectionne = ref<string | null>(null);

const fluxAffiches = computed(() =>
    (props.prevision?.flux ?? []).filter((f) => {
        if (moisSelectionne.value === null) {
            return true;
        }

        // Les échéances dépassées comptent dans le premier mois.
        const date =
            f.date < props.prevision!.depart ? props.prevision!.depart : f.date;

        return date.slice(0, 7) === moisSelectionne.value.slice(0, 7);
    }),
);
</script>

<template>
    <Head title="Prévision de trésorerie" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
            aide="tresorerie"
            title="Prévision de trésorerie"
            :description="
                prevision
                    ? `Disponibilités au ${formatDate(prevision.depart)}, puis échéances et opérations récurrentes.`
                    : 'Aucun exercice'
            "
        />

        <div class="grid grid-cols-2 gap-2">
            <NativeSelect
                aria-label="Exercice"
                :model-value="String(exercice ?? '')"
                :options="exercices"
                @update:model-value="(v) => filtrer('exercice', v)"
            />
            <NativeSelect
                aria-label="Horizon"
                :model-value="String(horizon)"
                :options="
                    horizons.map((h) => ({
                        value: String(h),
                        label: `${h} mois`,
                    }))
                "
                @update:model-value="(v) => filtrer('horizon', v)"
            />
        </div>

        <template v-if="prevision">
            <div class="grid grid-cols-2 gap-2 text-sm">
                <div class="rounded-xl border p-3">
                    <p class="text-muted-foreground">Disponible aujourd'hui</p>
                    <p
                        :class="
                            cn(
                                'font-semibold tabular-nums',
                                prevision.solde_initial < 0 &&
                                    'text-destructive',
                            )
                        "
                    >
                        {{ formatMontant(prevision.solde_initial) }}
                    </p>
                </div>
                <div class="rounded-xl border p-3">
                    <p class="text-muted-foreground">Point le plus bas</p>
                    <p
                        :class="
                            cn(
                                'font-semibold tabular-nums',
                                minimum < 0 && 'text-destructive',
                            )
                        "
                    >
                        {{ formatMontant(minimum) }}
                    </p>
                </div>
            </div>

            <section class="grid gap-1 rounded-xl border p-3">
                <h2 class="font-medium">Mois par mois</h2>
                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto_auto_auto] gap-x-3 text-xs text-muted-foreground"
                >
                    <span>Mois</span>
                    <span class="text-right">Entrées</span>
                    <span class="text-right">Sorties</span>
                    <span class="text-right">Solde fin</span>
                </div>
                <button
                    v-for="m in prevision.mois"
                    :key="m.mois"
                    type="button"
                    :class="
                        cn(
                            'grid grid-cols-[minmax(0,1fr)_auto_auto_auto] gap-x-3 rounded border-b border-border/50 py-1.5 text-left text-sm tabular-nums last:border-0',
                            moisSelectionne === m.mois && 'bg-muted',
                        )
                    "
                    :aria-pressed="moisSelectionne === m.mois"
                    @click="
                        moisSelectionne =
                            moisSelectionne === m.mois ? null : m.mois
                    "
                >
                    <span class="truncate">{{ mois(m.mois) }}</span>
                    <span class="text-right">{{
                        formatMontant(m.encaissements)
                    }}</span>
                    <span class="text-right">{{
                        formatMontant(m.decaissements)
                    }}</span>
                    <span
                        :class="
                            cn(
                                'text-right font-medium',
                                m.solde_fin < 0 && 'text-destructive',
                            )
                        "
                        >{{ formatMontant(m.solde_fin) }}</span
                    >
                </button>
                <p class="text-xs text-muted-foreground">
                    Touchez un mois pour n'afficher que ses mouvements.
                </p>
            </section>

            <section class="grid gap-1 rounded-xl border p-3">
                <h2 class="font-medium">
                    Mouvements prévus
                    <span
                        v-if="moisSelectionne"
                        class="font-normal text-muted-foreground"
                        >· {{ formatMois(moisSelectionne) }}</span
                    >
                </h2>
                <p
                    v-if="!fluxAffiches.length"
                    class="text-sm text-muted-foreground"
                >
                    Aucun mouvement prévu.
                </p>
                <div
                    v-for="(f, i) in fluxAffiches"
                    :key="i"
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 border-b border-border/50 py-1.5 text-sm last:border-0"
                >
                    <span class="min-w-0">
                        <span class="block truncate">{{ f.libelle }}</span>
                        <span class="text-xs text-muted-foreground">
                            {{ formatDate(f.date) }} · {{ origines[f.origine] }}
                            <span
                                v-if="f.en_retard"
                                class="font-medium text-amber-700 dark:text-amber-300"
                                >· en retard</span
                            >
                        </span>
                    </span>
                    <span
                        :class="
                            cn(
                                'text-right tabular-nums',
                                f.montant < 0
                                    ? 'text-destructive'
                                    : 'text-emerald-700 dark:text-emerald-400',
                            )
                        "
                        >{{ f.montant > 0 ? '+' : ''
                        }}{{ formatMontant(f.montant) }}</span
                    >
                </div>
            </section>

            <section class="grid gap-1 rounded-xl border p-3">
                <h2 class="font-medium">Disponibilités</h2>
                <p
                    v-if="!prevision.comptes.length"
                    class="text-sm text-muted-foreground"
                >
                    Aucun mouvement de banque ou de caisse.
                </p>
                <div
                    v-for="c in prevision.comptes"
                    :key="c.numero"
                    class="flex items-baseline gap-2 border-b border-border/50 py-1.5 text-sm last:border-0"
                >
                    <span class="font-mono text-xs text-muted-foreground">{{
                        c.numero
                    }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ c.libelle }}</span>
                    <span class="tabular-nums">{{
                        formatMontant(c.solde)
                    }}</span>
                </div>
            </section>
        </template>

        <section class="grid gap-2 rounded-xl border p-3">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-medium">Abonnements</h2>
                <Link
                    :href="modeles()"
                    class="flex items-center gap-1 text-sm text-primary underline-offset-4 hover:underline"
                >
                    <Repeat class="size-4" />Gérer
                </Link>
            </div>
            <p v-if="!abonnements.length" class="text-sm text-muted-foreground">
                Loyer, salaires, abonnements : planifiez un modèle d'écriture
                pour qu'il compte dans la prévision.
            </p>
            <div
                v-for="a in abonnements"
                :key="a.id"
                :class="
                    cn(
                        'border-b border-border/50 py-1.5 text-sm last:border-0',
                        !a.actif && 'opacity-60',
                    )
                "
            >
                <span class="block truncate">{{ a.nom }}</span>
                <span class="text-xs text-muted-foreground">
                    {{ a.periodicite }} · prochaine échéance le
                    {{ formatDate(a.prochaine_echeance) }}
                    <template v-if="!a.actif"> · arrêté</template>
                </span>
            </div>
        </section>

        <p class="text-xs text-muted-foreground">
            Disponibilités : banques et caisses (classe 5, hors placements et
            virements internes), écritures validées. Factures non lettrées
            attendues {{ delais.clients }} jours (clients) et
            {{ delais.fournisseurs }} jours (fournisseurs) après leur date ;
            celles déjà échues comptent dans le premier mois. Abonnements :
            lignes de banque ou de caisse à l'échéance, lignes clients et
            fournisseurs après le même délai.
        </p>
    </div>
</template>
