<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import TresorerieController from '@/actions/App/Http/Controllers/Comptabilite/TresorerieController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFiltres } from '@/composables/useFiltres';
import {
    aujourdhui,
    formatDate,
    formatMois,
    formatMontant,
} from '@/lib/format';
import { versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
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
    origine: 'client' | 'fournisseur' | 'recurrente';
    montant: number;
    en_retard: boolean;
};

type Operation = {
    id: number;
    libelle: string;
    sens: 'encaissement' | 'decaissement';
    montant: number;
    frequence: string;
    frequence_label: string;
    date_debut: string;
    date_fin: string | null;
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
    operations: Operation[];
    sens: Option[];
    frequences: Option[];
    delais: { clients: number; fournisseurs: number };
    peutModifier: boolean;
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
    recurrente: 'Récurrente',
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

// Opérations récurrentes.
const vide = () => ({
    libelle: '',
    sens: 'decaissement',
    montant: '',
    frequence: 'mensuelle',
    date_debut: aujourdhui(),
    date_fin: '',
    actif: true,
});
const formulaire = useForm(vide());
const enEdition = ref<number | null>(null);
const formulaireOuvert = ref(false);

function nouvelle() {
    enEdition.value = null;
    formulaire.defaults(vide());
    formulaire.reset();
    formulaire.clearErrors();
    formulaireOuvert.value = true;
}

function modifier(o: Operation) {
    enEdition.value = o.id;
    formulaire.defaults({
        libelle: o.libelle,
        sens: o.sens,
        montant: versSaisie(Math.round(o.montant * 100)),
        frequence: o.frequence,
        date_debut: o.date_debut,
        date_fin: o.date_fin ?? '',
        actif: o.actif,
    });
    formulaire.reset();
    formulaire.clearErrors();
    formulaireOuvert.value = true;
}

function enregistrer() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (formulaireOuvert.value = false),
    };
    const requete = formulaire.transform((d) => ({
        ...d,
        date_fin: d.date_fin || null,
    }));

    if (enEdition.value === null) {
        requete.post(TresorerieController.store().url, options);
    } else {
        requete.put(TresorerieController.update(enEdition.value).url, options);
    }
}

function supprimer(o: Operation) {
    router.delete(TresorerieController.destroy(o.id).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Prévision de trésorerie" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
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
                <h2 class="font-medium">Opérations récurrentes</h2>
                <Button
                    v-if="peutModifier"
                    size="sm"
                    variant="outline"
                    @click="nouvelle"
                >
                    <Plus class="size-4" />Ajouter
                </Button>
            </div>
            <p v-if="!operations.length" class="text-sm text-muted-foreground">
                Loyer, salaires, abonnements, subventions : ajoutez ce qui
                revient à date fixe.
            </p>
            <div
                v-for="o in operations"
                :key="o.id"
                :class="
                    cn(
                        'flex items-center gap-2 border-b border-border/50 py-1.5 text-sm last:border-0',
                        !o.actif && 'opacity-60',
                    )
                "
            >
                <span class="min-w-0 flex-1">
                    <span class="block truncate">{{ o.libelle }}</span>
                    <span class="text-xs text-muted-foreground">
                        {{ o.frequence_label }} · dès le
                        {{ formatDate(o.date_debut) }}
                        <template v-if="o.date_fin">
                            jusqu'au {{ formatDate(o.date_fin) }}</template
                        >
                        <template v-if="!o.actif"> · suspendue</template>
                    </span>
                </span>
                <span
                    :class="
                        cn(
                            'tabular-nums',
                            o.sens === 'decaissement'
                                ? 'text-destructive'
                                : 'text-emerald-700 dark:text-emerald-400',
                        )
                    "
                    >{{ o.sens === 'decaissement' ? '-' : '+'
                    }}{{ formatMontant(o.montant) }}</span
                >
                <template v-if="peutModifier">
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :aria-label="`Modifier ${o.libelle}`"
                        @click="modifier(o)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :aria-label="`Supprimer ${o.libelle}`"
                        @click="supprimer(o)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </template>
            </div>

            <form
                v-if="formulaireOuvert"
                class="grid gap-3 rounded-lg bg-muted/40 p-3"
                @submit.prevent="enregistrer"
            >
                <div class="grid gap-1">
                    <Label for="libelle">Libellé</Label>
                    <Input
                        id="libelle"
                        v-model="formulaire.libelle"
                        placeholder="Loyer du bureau"
                    />
                    <InputError :message="formulaire.errors.libelle" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="grid gap-1">
                        <Label for="sens">Sens</Label>
                        <NativeSelect
                            id="sens"
                            v-model="formulaire.sens"
                            :options="sens"
                        />
                        <InputError :message="formulaire.errors.sens" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="montant">Montant</Label>
                        <Input
                            id="montant"
                            v-model="formulaire.montant"
                            inputmode="decimal"
                        />
                        <InputError :message="formulaire.errors.montant" />
                    </div>
                </div>
                <div class="grid gap-1">
                    <Label for="frequence">Fréquence</Label>
                    <NativeSelect
                        id="frequence"
                        v-model="formulaire.frequence"
                        :options="frequences"
                    />
                    <InputError :message="formulaire.errors.frequence" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="grid gap-1">
                        <Label for="date_debut">Première échéance</Label>
                        <Input
                            id="date_debut"
                            v-model="formulaire.date_debut"
                            type="date"
                        />
                        <InputError :message="formulaire.errors.date_debut" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="date_fin">Dernière (facultatif)</Label>
                        <Input
                            id="date_fin"
                            v-model="formulaire.date_fin"
                            type="date"
                        />
                        <InputError :message="formulaire.errors.date_fin" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="formulaire.actif"
                        type="checkbox"
                        class="size-4"
                    />
                    Prendre en compte dans la prévision
                </label>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="formulaireOuvert = false"
                    >
                        Annuler
                    </Button>
                    <Button type="submit" :disabled="formulaire.processing">
                        Enregistrer
                    </Button>
                </div>
            </form>
        </section>

        <p class="text-xs text-muted-foreground">
            Disponibilités : banques et caisses (classe 5, hors placements et
            virements internes), écritures validées. Factures non lettrées
            attendues {{ delais.clients }} jours (clients) et
            {{ delais.fournisseurs }} jours (fournisseurs) après leur date ;
            celles déjà échues comptent dans le premier mois.
        </p>
    </div>
</template>
