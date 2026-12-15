<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Download, Pencil, Plus, Printer, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ProjetController from '@/actions/App/Http/Controllers/Comptabilite/ProjetController';
import BoutonsExport from '@/components/BoutonsExport.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import { projet as exporterProjet } from '@/routes/exports';
import { edit, exportMethod, index, show } from '@/routes/projets';
import type { Projet } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projets', href: index() },
            { title: 'Projet', href: '#' },
        ],
    },
});

type LigneExecution = {
    code: string;
    libelle: string;
    prevu: number;
    periode: number;
    cumul: number;
    ecart: number;
    taux: number | null;
};

type LigneRE = {
    numero: string;
    libelle: string;
    periode: number;
    cumul: number;
};

type Totaux = { periode: number; cumul: number };

type LigneBudget = {
    id: number;
    code: string;
    libelle: string;
    montant: string;
    utilisee: boolean;
};

const props = defineProps<{
    projet: Projet;
    lignesBudgetaires: LigneBudget[];
    filtres: { du: string; au: string; brouillard: boolean };
    execution: { lignes: LigneExecution[]; total: LigneExecution };
    ressourcesEmplois: {
        ressources: LigneRE[];
        emplois: LigneRE[];
        total_ressources: Totaux;
        total_emplois: Totaux;
        solde: Totaux;
    };
    reconciliation: {
        compte: string;
        ouverture: number;
        encaissements: number;
        decaissements: number;
        cloture: number;
        releve: number | null;
        ecart_releve: number | null;
        disponible: number;
        ecart_disponible: number;
    } | null;
    releve: string | null;
    onglet: 'execution' | 'ressources' | 'tresorerie' | 'budget';
    peutModifier: boolean;
}>();

const onglets = [
    { cle: 'execution', titre: 'Exécution budgétaire' },
    { cle: 'ressources', titre: 'Ressources et emplois' },
    { cle: 'tresorerie', titre: 'Réconciliation de trésorerie' },
    { cle: 'budget', titre: 'Budget' },
] as const;
const onglet = ref(props.onglet);

const { appliquer } = useFiltres(show(props.projet.id).url);

function filtrer(
    champ: 'du' | 'au' | 'brouillard' | 'releve',
    valeur: string | boolean,
) {
    const f = { ...props.filtres, releve: props.releve ?? '', [champ]: valeur };
    appliquer({
        du: f.du,
        au: f.au,
        brouillard: f.brouillard ? 1 : null,
        releve: f.releve || null,
        onglet: onglet.value,
    });
}

const lienExport = computed(
    () =>
        exportMethod(props.projet.id, {
            query: {
                du: props.filtres.du,
                au: props.filtres.au,
                ...(props.filtres.brouillard ? { brouillard: 1 } : {}),
            },
        }).url,
);

function lienRapport(format: 'xlsx' | 'pdf'): string {
    return exporterProjet(
        { projet: props.projet.id, format },
        {
            query: {
                du: props.filtres.du,
                au: props.filtres.au,
                ...(props.filtres.brouillard ? { brouillard: 1 } : {}),
                ...(props.releve ? { releve: props.releve } : {}),
            },
        },
    ).url;
}

function imprimer() {
    window.print();
}

const m = (v: number) => (v === 0 ? '-' : formatMontant(v));

/* ---------- Budget ---------- */

const page = usePage();
const erreurBudget = computed(
    () => (page.props.errors as Record<string, string>).budget,
);

const totalBudget = computed(() =>
    props.lignesBudgetaires.reduce((s, l) => s + Number(l.montant), 0),
);

const nouvelle = useForm({ code: '', libelle: '', montant: '' });

function ajouter() {
    nouvelle.post(ProjetController.storeLigne(props.projet.id).url, {
        preserveScroll: true,
        onSuccess: () => nouvelle.reset(),
    });
}

const enEdition = ref<number | null>(null);
const modification = useForm({ code: '', libelle: '', montant: '' });

function modifier(l: LigneBudget) {
    enEdition.value = l.id;
    modification.defaults({
        code: l.code,
        libelle: l.libelle,
        montant: versSaisie(Math.round(Number(l.montant) * 100)),
    });
    modification.reset();
    modification.clearErrors();
}

function enregistrer(l: LigneBudget) {
    modification.put(ProjetController.updateLigne(l.id).url, {
        preserveScroll: true,
        onSuccess: () => (enEdition.value = null),
    });
}

function supprimer(l: LigneBudget) {
    router.delete(ProjetController.destroyLigne(l.id).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Projet ${projet.code}`" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                :title="`${projet.code} · ${projet.intitule}`"
                :description="`${projet.bailleur ?? 'Bailleur non précisé'}${projet.convention ? ` · convention ${projet.convention}` : ''} · du ${formatDate(projet.date_debut)} au ${formatDate(projet.date_fin)}`"
            />
            <Button
                v-if="peutModifier"
                variant="outline"
                size="sm"
                class="shrink-0 print:hidden"
                as-child
            >
                <Link :href="edit(projet.id)"><Pencil />Modifier</Link>
            </Button>
        </div>

        <div class="grid gap-2 print:hidden">
            <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2">
                <Input
                    type="date"
                    aria-label="Du"
                    class="min-w-0"
                    :model-value="filtres.du"
                    @change="
                        (e: Event) =>
                            filtrer('du', (e.target as HTMLInputElement).value)
                    "
                />
                <Input
                    type="date"
                    aria-label="Au"
                    class="min-w-0"
                    :model-value="filtres.au"
                    @change="
                        (e: Event) =>
                            filtrer('au', (e.target as HTMLInputElement).value)
                    "
                />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        class="size-4"
                        :checked="filtres.brouillard"
                        @change="
                            (e: Event) =>
                                filtrer(
                                    'brouillard',
                                    (e.target as HTMLInputElement).checked,
                                )
                        "
                    />
                    Inclure le brouillard
                </label>
                <div class="flex flex-wrap gap-2">
                    <BoutonsExport
                        :excel="lienRapport('xlsx')"
                        :pdf="lienRapport('pdf')"
                    />
                    <Button variant="outline" size="sm" as-child>
                        <a :href="lienExport"><Download />CSV</a>
                    </Button>
                    <Button variant="outline" size="sm" @click="imprimer">
                        <Printer />Imprimer
                    </Button>
                </div>
            </div>
            <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                <button
                    v-for="o in onglets"
                    :key="o.cle"
                    type="button"
                    :class="
                        cn(
                            'shrink-0 rounded-full border px-3 py-1 text-sm',
                            o.cle === onglet
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'hover:bg-muted',
                        )
                    "
                    @click="onglet = o.cle"
                >
                    {{ o.titre }}
                </button>
            </nav>
        </div>

        <!-- Exécution budgétaire -->
        <template v-if="onglet === 'execution'">
            <p
                v-if="!execution.lignes.length"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Aucune ligne budgétaire. Saisissez le budget dans l'onglet
                Budget.
            </p>
            <table v-else class="w-full text-sm tabular-nums print:text-[9pt]">
                <thead class="border-b text-muted-foreground">
                    <tr>
                        <th class="p-1.5 text-left font-medium">
                            Ligne budgétaire
                        </th>
                        <th class="p-1.5 text-right font-medium">Prévu</th>
                        <th
                            class="hidden p-1.5 text-right font-medium md:table-cell print:table-cell"
                        >
                            Période
                        </th>
                        <th class="p-1.5 text-right font-medium">Réalisé</th>
                        <th
                            class="hidden p-1.5 text-right font-medium md:table-cell print:table-cell"
                        >
                            Disponible
                        </th>
                        <th class="p-1.5 text-right font-medium">%</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="l in [...execution.lignes, execution.total]"
                        :key="l.code + l.libelle"
                        :class="
                            cn(
                                'border-b border-border/50',
                                l === execution.total &&
                                    'bg-muted/50 font-semibold',
                            )
                        "
                    >
                        <td class="p-1.5">
                            <span
                                v-if="l.code"
                                class="mr-1 font-mono text-xs text-muted-foreground"
                                >{{ l.code }}</span
                            >{{ l.libelle }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.prevu) }}
                        </td>
                        <td
                            class="hidden p-1.5 text-right whitespace-nowrap md:table-cell print:table-cell"
                        >
                            {{ m(l.periode) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.cumul) }}
                        </td>
                        <td
                            :class="
                                cn(
                                    'hidden p-1.5 text-right whitespace-nowrap md:table-cell print:table-cell',
                                    l.ecart < 0 && 'text-destructive',
                                )
                            "
                        >
                            {{ m(l.ecart) }}
                        </td>
                        <td
                            :class="
                                cn(
                                    'p-1.5 text-right whitespace-nowrap',
                                    (l.taux ?? 0) > 100 && 'text-destructive',
                                )
                            "
                        >
                            {{ l.taux === null ? '' : `${l.taux}` }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="text-xs text-muted-foreground print:hidden">
                Réalisé : charges (hors dotations) et immobilisations imputées
                au projet, depuis le début du projet jusqu'au
                {{ formatDate(filtres.au) }}. Période : du
                {{ formatDate(filtres.du) }} au {{ formatDate(filtres.au) }}.
            </p>
        </template>

        <!-- Ressources et emplois -->
        <template v-else-if="onglet === 'ressources'">
            <table class="w-full text-sm tabular-nums print:text-[9pt]">
                <thead class="border-b text-muted-foreground">
                    <tr>
                        <th class="p-1.5 text-left font-medium">Rubrique</th>
                        <th class="p-1.5 text-right font-medium">Période</th>
                        <th class="p-1.5 text-right font-medium">Cumul</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="bg-muted/30">
                        <td colspan="3" class="p-1.5 font-semibold">
                            Ressources
                        </td>
                    </tr>
                    <tr
                        v-for="l in ressourcesEmplois.ressources"
                        :key="`r${l.numero}`"
                        class="border-b border-border/50"
                    >
                        <td class="p-1.5">
                            <span
                                class="mr-1 font-mono text-xs text-muted-foreground"
                                >{{ l.numero }}</span
                            >{{ l.libelle }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.periode) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.cumul) }}
                        </td>
                    </tr>
                    <tr class="border-b font-semibold">
                        <td class="p-1.5">Total ressources</td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(ressourcesEmplois.total_ressources.periode) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(ressourcesEmplois.total_ressources.cumul) }}
                        </td>
                    </tr>
                    <tr class="bg-muted/30">
                        <td colspan="3" class="p-1.5 font-semibold">Emplois</td>
                    </tr>
                    <tr
                        v-for="l in ressourcesEmplois.emplois"
                        :key="`e${l.numero}${l.libelle}`"
                        class="border-b border-border/50"
                    >
                        <td class="p-1.5">
                            <span
                                class="mr-1 font-mono text-xs text-muted-foreground"
                                >{{ l.numero }}</span
                            >{{ l.libelle }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.periode) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(l.cumul) }}
                        </td>
                    </tr>
                    <tr class="border-b font-semibold">
                        <td class="p-1.5">Total emplois</td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(ressourcesEmplois.total_emplois.periode) }}
                        </td>
                        <td class="p-1.5 text-right whitespace-nowrap">
                            {{ m(ressourcesEmplois.total_emplois.cumul) }}
                        </td>
                    </tr>
                    <tr class="bg-muted/50 font-semibold">
                        <td class="p-1.5">Solde (fonds disponibles)</td>
                        <td
                            :class="
                                cn(
                                    'p-1.5 text-right whitespace-nowrap',
                                    ressourcesEmplois.solde.periode < 0 &&
                                        'text-destructive',
                                )
                            "
                        >
                            {{ m(ressourcesEmplois.solde.periode) }}
                        </td>
                        <td
                            :class="
                                cn(
                                    'p-1.5 text-right whitespace-nowrap',
                                    ressourcesEmplois.solde.cumul < 0 &&
                                        'text-destructive',
                                )
                            "
                        >
                            {{ m(ressourcesEmplois.solde.cumul) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="text-xs text-muted-foreground print:hidden">
                Ressources : fonds reçus imputés au projet (subventions, fonds
                des bailleurs, comptes 1, 4 et 7). Emplois : charges (hors 68 et
                69) et immobilisations imputées. Règles internes par défaut : le
                bailleur peut imposer ses propres règles d'éligibilité, de
                période et de cofinancement.
            </p>
        </template>

        <template v-else-if="onglet === 'tresorerie'">
            <p
                v-if="!reconciliation"
                class="rounded-xl border p-3 text-sm text-muted-foreground"
            >
                Aucun compte bancaire dédié. Choisissez-le dans la fiche du
                projet (Modifier).
            </p>
            <template v-else>
                <table class="w-full text-sm tabular-nums print:text-[9pt]">
                    <tbody class="divide-y">
                        <tr>
                            <td class="p-1.5 text-muted-foreground" colspan="2">
                                Compte {{ reconciliation.compte }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">
                                Solde au {{ formatDate(filtres.du) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(reconciliation.ouverture) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">+ Encaissements</td>
                            <td class="p-1.5 text-right">
                                {{
                                    formatMontant(reconciliation.encaissements)
                                }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">− Décaissements</td>
                            <td class="p-1.5 text-right">
                                {{
                                    formatMontant(reconciliation.decaissements)
                                }}
                            </td>
                        </tr>
                        <tr class="font-semibold">
                            <td class="p-1.5">
                                Solde comptable au {{ formatDate(filtres.au) }}
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(reconciliation.cloture) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">
                                Solde selon le relevé bancaire
                            </td>
                            <td class="p-1.5 text-right">
                                <Input
                                    :model-value="releve ?? ''"
                                    inputmode="decimal"
                                    aria-label="Solde selon le relevé bancaire"
                                    class="ml-auto h-8 w-32 text-right print:hidden"
                                    @change="
                                        (e: Event) =>
                                            filtrer(
                                                'releve',
                                                (e.target as HTMLInputElement)
                                                    .value,
                                            )
                                    "
                                />
                                <span class="hidden print:inline">{{
                                    reconciliation.releve === null
                                        ? ''
                                        : formatMontant(reconciliation.releve)
                                }}</span>
                            </td>
                        </tr>
                        <tr v-if="reconciliation.ecart_releve !== null">
                            <td class="p-1.5">
                                Écart à justifier (chèques non encaissés,
                                frais…)
                            </td>
                            <td
                                :class="[
                                    'p-1.5 text-right font-semibold',
                                    reconciliation.ecart_releve !== 0 &&
                                        'text-destructive',
                                ]"
                            >
                                {{ formatMontant(reconciliation.ecart_releve) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">
                                Fonds disponibles selon ressources et emplois
                            </td>
                            <td class="p-1.5 text-right">
                                {{ formatMontant(reconciliation.disponible) }}
                            </td>
                        </tr>
                        <tr>
                            <td class="p-1.5">
                                Différence avec la trésorerie (dettes, créances,
                                opérations non imputées)
                            </td>
                            <td class="p-1.5 text-right">
                                {{
                                    formatMontant(
                                        reconciliation.ecart_disponible,
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </template>
        </template>

        <!-- Budget -->
        <template v-else>
            <InputError :message="erreurBudget" />
            <ul class="divide-y rounded-xl border">
                <li
                    v-for="l in lignesBudgetaires"
                    :key="l.id"
                    class="grid gap-2 p-3"
                >
                    <form
                        v-if="enEdition === l.id"
                        class="grid gap-2 sm:grid-cols-[6rem_minmax(0,1fr)_9rem_auto]"
                        @submit.prevent="enregistrer(l)"
                    >
                        <Input
                            v-model="modification.code"
                            aria-label="Code"
                            maxlength="20"
                            required
                        />
                        <Input
                            v-model="modification.libelle"
                            aria-label="Libellé"
                            required
                        />
                        <Input
                            v-model="modification.montant"
                            aria-label="Montant prévu"
                            inputmode="decimal"
                            class="text-right tabular-nums"
                            required
                        />
                        <div class="flex gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="modification.processing"
                            >
                                OK
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="enEdition = null"
                            >
                                Annuler
                            </Button>
                        </div>
                        <InputError
                            class="sm:col-span-4"
                            :message="
                                modification.errors.code ??
                                modification.errors.libelle ??
                                modification.errors.montant
                            "
                        />
                    </form>
                    <div v-else class="flex items-center gap-3">
                        <span
                            class="w-16 shrink-0 font-mono text-xs text-muted-foreground"
                            >{{ l.code }}</span
                        >
                        <span class="min-w-0 flex-1 text-sm">{{
                            l.libelle
                        }}</span>
                        <span class="text-sm tabular-nums">{{
                            formatMontant(l.montant)
                        }}</span>
                        <template v-if="peutModifier">
                            <Button
                                variant="ghost"
                                size="sm"
                                :aria-label="`Modifier ${l.code}`"
                                @click="modifier(l)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                :disabled="l.utilisee"
                                :title="
                                    l.utilisee
                                        ? 'Des écritures y sont imputées'
                                        : 'Supprimer'
                                "
                                :aria-label="`Supprimer ${l.code}`"
                                @click="supprimer(l)"
                            >
                                <Trash2 />
                            </Button>
                        </template>
                    </div>
                </li>
                <li
                    class="flex items-center justify-between p-3 text-sm font-semibold"
                >
                    <span>Budget total</span>
                    <span class="tabular-nums">{{
                        formatMontant(totalBudget)
                    }}</span>
                </li>
            </ul>

            <form
                v-if="peutModifier"
                class="grid gap-2 rounded-xl border border-dashed p-3 sm:grid-cols-[6rem_minmax(0,1fr)_9rem_auto]"
                @submit.prevent="ajouter"
            >
                <Input
                    v-model="nouvelle.code"
                    aria-label="Code de la ligne"
                    placeholder="Code"
                    maxlength="20"
                    required
                />
                <Input
                    v-model="nouvelle.libelle"
                    aria-label="Libellé de la ligne"
                    placeholder="Ex. Formation des agents"
                    required
                />
                <Input
                    v-model="nouvelle.montant"
                    aria-label="Montant prévu"
                    placeholder="Montant prévu"
                    inputmode="decimal"
                    class="text-right tabular-nums"
                    required
                />
                <Button type="submit" :disabled="nouvelle.processing">
                    <Plus />Ajouter
                </Button>
                <InputError
                    class="sm:col-span-4"
                    :message="
                        nouvelle.errors.code ??
                        nouvelle.errors.libelle ??
                        nouvelle.errors.montant
                    "
                />
            </form>
        </template>
    </div>
</template>
