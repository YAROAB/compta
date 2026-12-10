<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import BudgetController from '@/actions/App/Http/Controllers/Comptabilite/BudgetController';
import CompteSelect from '@/components/CompteSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFiltres } from '@/composables/useFiltres';
import { formatMontant } from '@/lib/format';
import { enCentimes, versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import { index } from '@/routes/budget';
import type { CompteCompact, Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Budget', href: index() }],
    },
});

type Ligne = {
    compte_id: number;
    numero: string;
    libelle: string;
    classe: number;
    budget: number[];
    realise: number[];
    total_budget: number;
    total_realise: number;
    budget_a_date: number;
    realise_a_date: number;
};

type Totaux = {
    budget: number;
    realise: number;
    budget_a_date: number;
    realise_a_date: number;
};

const props = defineProps<{
    exercices: Option[];
    exercice: number | null;
    brouillard: boolean;
    suivi: {
        periodes: { id: number; numero: number; date_debut: string }[];
        lignes: Ligne[];
        totaux: Record<string, Totaux>;
        hors_budget: Record<string, number>;
        a_date: string | null;
    } | null;
    comptes: CompteCompact[];
    aPrecedent: boolean;
    peutModifier: boolean;
}>();

const { appliquer } = useFiltres(index().url);

function filtrer(champ: 'exercice' | 'brouillard', valeur: string | boolean) {
    appliquer({
        exercice: props.exercice,
        brouillard: props.brouillard ? 1 : null,
        [champ]: typeof valeur === 'boolean' ? (valeur ? 1 : null) : valeur,
    });
}

const moisCourt = new Intl.DateTimeFormat('fr-FR', {
    month: 'short',
    timeZone: 'UTC',
});
const mois = (iso: string) => moisCourt.format(new Date(`${iso}T00:00:00Z`));

const sections = computed(() =>
    props.suivi
        ? [
              { classe: 6, titre: 'Charges' },
              { classe: 7, titre: 'Produits' },
          ].map((s) => ({
              ...s,
              lignes: props.suivi!.lignes.filter((l) => l.classe === s.classe),
              totaux: props.suivi!.totaux[s.classe],
              horsBudget: props.suivi!.hors_budget[s.classe] ?? 0,
          }))
        : [],
);

/** Taux de réalisation, en pourcentage. */
function taux(realise: number, budget: number): number | null {
    return budget > 0 ? Math.round((realise / budget) * 100) : null;
}

/** Une charge qui dépasse, un produit en retrait : à surveiller. */
function alerte(classe: number, realise: number, budget: number): boolean {
    return classe === 6 ? realise > budget : realise < budget;
}

const ouverts = ref<Set<number>>(new Set());

function basculer(id: number) {
    const s = new Set(ouverts.value);

    if (s.has(id)) {
        s.delete(id);
    } else {
        s.add(id);
    }

    ouverts.value = s;
}

// Saisie d'un budget : un montant par mois.
const formulaire = useForm<{
    exercice_id: number | null;
    compte_id: number | null;
    montants: Record<number, string>;
}>({
    exercice_id: props.exercice,
    compte_id: null,
    montants: {},
});
const annuel = ref('');

const totalSaisi = computed(() =>
    Object.values(formulaire.montants).reduce((s, m) => s + enCentimes(m), 0),
);

function repartir() {
    const periodes = props.suivi?.periodes ?? [];
    const total = enCentimes(annuel.value);

    if (!periodes.length || total <= 0) {
        return;
    }

    // Part entière au franc près, le reste sur le dernier mois.
    const part = Math.floor(total / periodes.length / 100) * 100;
    formulaire.montants = Object.fromEntries(
        periodes.map((p, i) => [
            p.id,
            versSaisie(
                i === periodes.length - 1
                    ? total - part * (periodes.length - 1)
                    : part,
            ),
        ]),
    );
}

function modifier(l: Ligne) {
    formulaire.compte_id = l.compte_id;
    formulaire.montants = Object.fromEntries(
        (props.suivi?.periodes ?? []).map((p, i) => [
            p.id,
            l.budget[i] ? versSaisie(Math.round(l.budget[i] * 100)) : '',
        ]),
    );
    annuel.value = '';
    formulaire.clearErrors();
    document
        .getElementById('saisie-budget')
        ?.scrollIntoView({ behavior: 'smooth' });
}

function enregistrer() {
    formulaire.exercice_id = props.exercice;
    formulaire.post(BudgetController.store().url, {
        preserveScroll: true,
        onSuccess: () => {
            formulaire.compte_id = null;
            formulaire.montants = {};
            annuel.value = '';
        },
    });
}

function supprimer(l: Ligne) {
    if (props.exercice === null) {
        return;
    }

    router.delete(BudgetController.destroy([props.exercice, l.compte_id]).url, {
        preserveScroll: true,
    });
}

const variation = ref('0');

function reprendre() {
    if (props.exercice === null) {
        return;
    }

    router.post(
        BudgetController.reprendre(props.exercice).url,
        { variation: Number(variation.value) || 0 },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Budget" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <Heading
            aide="budget"
            title="Budget"
            description="Budget par compte et par mois, comparé au réalisé."
        />

        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2">
            <NativeSelect
                aria-label="Exercice"
                :model-value="String(exercice ?? '')"
                :options="exercices"
                @update:model-value="(v) => filtrer('exercice', v)"
            />
            <label class="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    class="size-4"
                    :checked="brouillard"
                    @change="
                        (e: Event) =>
                            filtrer(
                                'brouillard',
                                (e.target as HTMLInputElement).checked,
                            )
                    "
                />
                Brouillard
            </label>
        </div>

        <p v-if="!suivi" class="text-sm text-muted-foreground">
            Créez d'abord un exercice.
        </p>

        <template v-else>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <div
                    v-for="s in sections"
                    :key="s.classe"
                    class="rounded-xl border p-3"
                >
                    <p class="text-muted-foreground">{{ s.titre }} à date</p>
                    <p class="font-semibold tabular-nums">
                        {{ formatMontant(s.totaux.realise_a_date) }}
                    </p>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        sur {{ formatMontant(s.totaux.budget_a_date) }}
                        budgétés
                        <span
                            v-if="
                                taux(
                                    s.totaux.realise_a_date,
                                    s.totaux.budget_a_date,
                                ) !== null
                            "
                            :class="
                                alerte(
                                    s.classe,
                                    s.totaux.realise_a_date,
                                    s.totaux.budget_a_date,
                                ) && 'font-medium text-destructive'
                            "
                        >
                            ·
                            {{
                                taux(
                                    s.totaux.realise_a_date,
                                    s.totaux.budget_a_date,
                                )
                            }}
                            %
                        </span>
                    </p>
                </div>
            </div>

            <section
                v-for="s in sections"
                :key="s.classe"
                class="grid gap-2 rounded-xl border p-3"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-medium">{{ s.titre }}</h2>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ formatMontant(s.totaux.realise) }} /
                        {{ formatMontant(s.totaux.budget) }} sur l'exercice
                    </span>
                </div>
                <p
                    v-if="!s.lignes.length"
                    class="text-sm text-muted-foreground"
                >
                    Aucun compte budgété.
                </p>

                <div
                    v-for="l in s.lignes"
                    :key="l.compte_id"
                    class="grid gap-1 border-b border-border/50 pb-2 last:border-0"
                >
                    <div class="flex items-start gap-2">
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 items-start gap-1 text-left text-sm"
                            :aria-expanded="ouverts.has(l.compte_id)"
                            @click="basculer(l.compte_id)"
                        >
                            <ChevronDown
                                :class="
                                    cn(
                                        'mt-0.5 size-4 shrink-0 transition-transform',
                                        !ouverts.has(l.compte_id) &&
                                            '-rotate-90',
                                    )
                                "
                            />
                            <span class="min-w-0">
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ l.numero }}</span
                                >
                                {{ l.libelle }}
                            </span>
                        </button>
                        <template v-if="peutModifier">
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="`Modifier le budget de ${l.numero}`"
                                @click="modifier(l)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="`Supprimer le budget de ${l.numero}`"
                                @click="supprimer(l)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </template>
                    </div>

                    <div
                        class="grid grid-cols-3 gap-2 pl-5 text-xs tabular-nums"
                    >
                        <span>
                            <span class="block text-muted-foreground"
                                >Budget à date</span
                            >
                            {{ formatMontant(l.budget_a_date) }}
                        </span>
                        <span>
                            <span class="block text-muted-foreground"
                                >Réalisé</span
                            >
                            {{ formatMontant(l.realise_a_date) }}
                        </span>
                        <span
                            :class="
                                alerte(
                                    l.classe,
                                    l.realise_a_date,
                                    l.budget_a_date,
                                ) && 'font-medium text-destructive'
                            "
                        >
                            <span class="block text-muted-foreground"
                                >Écart</span
                            >
                            {{
                                formatMontant(
                                    l.realise_a_date - l.budget_a_date,
                                )
                            }}
                        </span>
                    </div>
                    <div
                        class="ml-5 h-1.5 overflow-hidden rounded-full bg-muted"
                        role="presentation"
                    >
                        <div
                            :class="
                                cn(
                                    'h-full rounded-full bg-primary',
                                    alerte(
                                        l.classe,
                                        l.realise_a_date,
                                        l.budget_a_date,
                                    ) && 'bg-destructive',
                                )
                            "
                            :style="{
                                width: `${Math.min(100, taux(l.total_realise, l.total_budget) ?? 0)}%`,
                            }"
                        />
                    </div>

                    <div
                        v-if="ouverts.has(l.compte_id)"
                        class="mt-1 grid grid-cols-[3rem_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)] gap-x-2 pl-5 text-xs tabular-nums"
                    >
                        <span class="text-muted-foreground">Mois</span>
                        <span class="text-right text-muted-foreground"
                            >Budget</span
                        >
                        <span class="text-right text-muted-foreground"
                            >Réalisé</span
                        >
                        <span class="text-right text-muted-foreground"
                            >Écart</span
                        >
                        <template v-for="(p, i) in suivi.periodes" :key="p.id">
                            <span>{{ mois(p.date_debut) }}</span>
                            <span class="text-right">{{
                                formatMontant(l.budget[i])
                            }}</span>
                            <span class="text-right">{{
                                formatMontant(l.realise[i])
                            }}</span>
                            <span
                                :class="
                                    cn(
                                        'text-right',
                                        alerte(
                                            l.classe,
                                            l.realise[i],
                                            l.budget[i],
                                        ) && 'text-destructive',
                                    )
                                "
                                >{{
                                    formatMontant(l.realise[i] - l.budget[i])
                                }}</span
                            >
                        </template>
                        <span class="font-semibold">Total</span>
                        <span class="text-right font-semibold">{{
                            formatMontant(l.total_budget)
                        }}</span>
                        <span class="text-right font-semibold">{{
                            formatMontant(l.total_realise)
                        }}</span>
                        <span class="text-right font-semibold">{{
                            formatMontant(l.total_realise - l.total_budget)
                        }}</span>
                    </div>
                </div>

                <p
                    v-if="s.horsBudget !== 0"
                    class="text-xs text-muted-foreground tabular-nums"
                >
                    Réalisé sur des comptes non budgétés :
                    {{ formatMontant(s.horsBudget) }}.
                </p>
            </section>

            <section
                v-if="peutModifier"
                id="saisie-budget"
                class="grid gap-3 rounded-xl border p-3"
            >
                <h2 class="font-medium">Budgéter un compte</h2>
                <div class="grid gap-1">
                    <Label for="compte_budget"
                        >Compte de charge ou de produit</Label
                    >
                    <CompteSelect
                        id="compte_budget"
                        v-model="formulaire.compte_id"
                        :comptes="comptes"
                        :invalide="!!formulaire.errors.compte_id"
                    />
                    <InputError :message="formulaire.errors.compte_id" />
                    <p class="text-xs text-muted-foreground">
                        Un compte de regroupement (ex. 62) couvre tous ses
                        sous-comptes.
                    </p>
                </div>

                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2"
                >
                    <div class="grid gap-1">
                        <Label for="annuel">Montant annuel</Label>
                        <Input
                            id="annuel"
                            v-model="annuel"
                            inputmode="decimal"
                            placeholder="1 200 000"
                        />
                    </div>
                    <Button variant="outline" type="button" @click="repartir">
                        Répartir sur les mois
                    </Button>
                </div>

                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div
                        v-for="p in suivi.periodes"
                        :key="p.id"
                        class="grid gap-1"
                    >
                        <Label :for="`mois-${p.id}`" class="text-xs">{{
                            mois(p.date_debut)
                        }}</Label>
                        <Input
                            :id="`mois-${p.id}`"
                            v-model="formulaire.montants[p.id]"
                            inputmode="decimal"
                            placeholder="0"
                        />
                    </div>
                </div>
                <InputError
                    :message="
                        formulaire.errors.montants ??
                        Object.entries(formulaire.errors).find(([c]) =>
                            c.startsWith('montants.'),
                        )?.[1]
                    "
                />

                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm text-muted-foreground tabular-nums">
                        Total : {{ formatMontant(totalSaisi / 100) }}
                    </span>
                    <Button
                        :disabled="
                            formulaire.processing || !formulaire.compte_id
                        "
                        @click="enregistrer"
                    >
                        Enregistrer
                    </Button>
                </div>
            </section>

            <section
                v-if="peutModifier && aPrecedent"
                class="grid gap-2 rounded-xl border p-3"
            >
                <h2 class="font-medium">
                    Préparer depuis l'exercice précédent
                </h2>
                <p class="text-sm text-muted-foreground">
                    Reprend le réalisé de l'exercice précédent, mois par mois et
                    compte par compte. Le budget actuel de l'exercice est
                    remplacé.
                </p>
                <div
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2"
                >
                    <div class="grid gap-1">
                        <Label for="variation">Variation (%)</Label>
                        <Input
                            id="variation"
                            v-model="variation"
                            type="number"
                            min="-90"
                            max="200"
                        />
                    </div>
                    <Button variant="outline" @click="reprendre">
                        Préparer le budget
                    </Button>
                </div>
            </section>
        </template>
    </div>
</template>
