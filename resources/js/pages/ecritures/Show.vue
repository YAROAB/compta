<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BookmarkPlus,
    CheckCircle2,
    History,
    Pencil,
    Split,
    Trash2,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AnalytiqueController from '@/actions/App/Http/Controllers/Comptabilite/AnalytiqueController';
import EcritureController from '@/actions/App/Http/Controllers/Comptabilite/EcritureController';
import ModeleEcritureController from '@/actions/App/Http/Controllers/Comptabilite/ModeleEcritureController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PlanningModeleFields from '@/components/PlanningModeleFields.vue';
import VentilationAnalytique from '@/components/VentilationAnalytique.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    aujourdhui,
    formatDate,
    formatDateHeure,
    formatMontant,
} from '@/lib/format';
import { edit, index, show } from '@/routes/ecritures';
import type { Option, PlanAnalytiqueSaisie, VentilationSaisie } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Écritures', href: index() },
            { title: 'Écriture', href: '#' },
        ],
    },
});

type Ligne = {
    id: number;
    compte: string;
    compte_libelle: string;
    tiers: string | null;
    taxe: { libelle: string; base: string } | null;
    imputation: string | null;
    libelle: string | null;
    debit: string;
    credit: string;
    ventilable: boolean;
    ventilations: {
        section_id: number;
        plan_id: number;
        section: string;
        montant: string;
    }[];
};

type Lien = { id: number; numero: string | null };

const props = defineProps<{
    ecriture: {
        id: number;
        numero: string | null;
        journal: string;
        date: string;
        reference: string | null;
        libelle: string;
        montant: string;
        statut: 'brouillard' | 'validee';
        statut_label: string;
        auteur: string | null;
        validateur: string | null;
        validee_le: string | null;
        contrepassation: Lien | null;
        contrepassation_de: Lien | null;
        pieces: { nom: string; url: string }[];
        lignes: Ligne[];
    };
    peutModifier: boolean;
    peutValider: boolean;
    peutContrePasser: boolean;
    historique:
        | {
              id: number;
              action: string;
              utilisateur: string | null;
              le: string;
          }[]
        | null;
    peutSaisir?: boolean;
    periodicites?: Option[];
    plansAnalytiques?: PlanAnalytiqueSaisie[];
}>();

const enregistrementModele = ref(false);

const page = usePage();
const erreurs = computed(() => page.props.errors as Record<string, string>);

const enCours = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (enCours.value = true),
    onFinish: () => (enCours.value = false),
};

const brouillard = computed(() => props.ecriture.statut === 'brouillard');

function valider() {
    router.post(EcritureController.valider(props.ecriture.id).url, {}, options);
}

const suppression = ref(false);

function supprimer() {
    router.delete(EcritureController.destroy(props.ecriture.id).url, options);
}

const contrePassation = ref(false);
const dateContrePassation = ref(aujourdhui());

function contrePasser() {
    router.post(
        EcritureController.contrepasser(props.ecriture.id).url,
        { date: dateContrePassation.value },
        { ...options, onSuccess: () => (contrePassation.value = false) },
    );
}

const details = (l: Ligne) =>
    [
        l.tiers,
        l.libelle,
        l.taxe ? `${l.taxe.libelle} sur ${formatMontant(l.taxe.base)}` : null,
        l.imputation ? `Projet ${l.imputation}` : null,
        analytique(l),
    ]
        .filter(Boolean)
        .join(' · ');

/* ---------- Ventilation analytique ---------- */

/** « Analytique : SIEGE Siège (60 000), ZINDER Agence (40 000) » */
function analytique(l: Ligne) {
    if (l.ventilations.length === 0) {
        return null;
    }

    const seule = l.ventilations.length === 1;

    return `Analytique : ${l.ventilations
        .map((v) =>
            seule ? v.section : `${v.section} (${formatMontant(v.montant)})`,
        )
        .join(', ')}`;
}

const peutVentiler = (l: Ligne) =>
    !!props.peutSaisir &&
    l.ventilable &&
    (props.plansAnalytiques ?? []).length > 0;

const ligneVentilee = ref<Ligne | null>(null);
const ventilations = ref<VentilationSaisie[]>([]);

function ouvrirVentilation(l: Ligne) {
    // Section seule sur son plan : elle suit le montant de la ligne.
    ventilations.value = l.ventilations.map((v) => ({
        section_id: v.section_id,
        montant:
            l.ventilations.filter((w) => w.plan_id === v.plan_id).length === 1
                ? ''
                : String(Number(v.montant)).replace('.', ','),
    }));
    ligneVentilee.value = l;
}

function ventiler() {
    if (!ligneVentilee.value) {
        return;
    }

    router.put(
        AnalytiqueController.ventiler(ligneVentilee.value.id).url,
        { ventilations: ventilations.value },
        { ...options, onSuccess: () => (ligneVentilee.value = null) },
    );
}

const centimes = (l: Ligne) =>
    Math.round((Number(l.debit) + Number(l.credit)) * 100);

const montant = (valeur: string) =>
    Number(valeur) === 0 ? '' : formatMontant(valeur);

const dateValidation = computed(() =>
    props.ecriture.validee_le
        ? new Intl.DateTimeFormat('fr-FR', {
              dateStyle: 'short',
              timeStyle: 'short',
          }).format(new Date(props.ecriture.validee_le))
        : null,
);
</script>

<template>
    <Head :title="ecriture.numero ?? 'Brouillard'" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                :title="ecriture.libelle"
                :description="`${ecriture.journal} · ${formatDate(ecriture.date)}${ecriture.reference ? ` · Pièce ${ecriture.reference}` : ''}`"
            />
            <Badge
                v-if="brouillard"
                variant="outline"
                class="border-amber-400 text-amber-700 dark:text-amber-300"
            >
                Brouillard
            </Badge>
            <Badge v-else variant="secondary">
                <CheckCircle2 class="size-3" />{{ ecriture.numero }}
            </Badge>
        </div>

        <p
            v-if="ecriture.contrepassation_de"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Contre-passation de l'écriture
            <Link
                :href="show(ecriture.contrepassation_de.id)"
                class="font-medium underline"
            >
                {{ ecriture.contrepassation_de.numero }}
            </Link>
            .
        </p>
        <p
            v-if="ecriture.contrepassation"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Annulée par l'écriture
            <Link
                :href="show(ecriture.contrepassation.id)"
                class="font-medium underline"
            >
                {{ ecriture.contrepassation.numero ?? 'au brouillard' }}
            </Link>
            .
        </p>
        <p
            v-if="ecriture.pieces.length"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Pièce justificative :
            <template v-for="(p, i) in ecriture.pieces" :key="p.url">
                <span v-if="i > 0">, </span>
                <a :href="p.url" target="_blank" class="font-medium underline">
                    {{ p.nom }}
                </a>
            </template>
        </p>

        <InputError :message="erreurs.ecriture" />

        <!-- Mobile : une carte par ligne. -->
        <ul class="divide-y rounded-xl border md:hidden">
            <li v-for="l in ecriture.lignes" :key="l.id" class="grid gap-1 p-3">
                <div class="flex items-baseline gap-2">
                    <span class="font-mono text-sm font-medium">
                        {{ l.compte }}
                    </span>
                    <span class="min-w-0 flex-1 truncate text-sm">
                        {{ l.compte_libelle }}
                    </span>
                </div>
                <p v-if="details(l)" class="text-sm text-muted-foreground">
                    {{ details(l) }}
                </p>
                <button
                    v-if="peutVentiler(l)"
                    type="button"
                    class="flex items-center gap-1 justify-self-start text-sm underline underline-offset-4"
                    @click="ouvrirVentilation(l)"
                >
                    <Split class="size-3.5" />
                    {{
                        l.ventilations.length
                            ? 'Modifier la ventilation'
                            : 'Ventiler'
                    }}
                </button>
                <p class="text-right tabular-nums">
                    <span v-if="Number(l.debit)">
                        <span class="text-xs text-muted-foreground">Débit</span>
                        {{ formatMontant(l.debit) }}
                    </span>
                    <span v-else>
                        <span class="text-xs text-muted-foreground">
                            Crédit
                        </span>
                        {{ formatMontant(l.credit) }}
                    </span>
                </p>
            </li>
            <li class="flex justify-between p-3 font-medium">
                <span>Total</span>
                <span class="tabular-nums">
                    {{ formatMontant(ecriture.montant) }}
                </span>
            </li>
        </ul>

        <!-- Bureau : tableau classique débit / crédit. -->
        <table class="hidden w-full rounded-xl border text-sm md:table">
            <thead class="bg-muted/50 text-left text-muted-foreground">
                <tr>
                    <th class="p-2 font-medium">Compte</th>
                    <th class="p-2 font-medium">Tiers / libellé</th>
                    <th class="p-2 text-right font-medium">Débit</th>
                    <th class="p-2 text-right font-medium">Crédit</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <tr v-for="l in ecriture.lignes" :key="l.id">
                    <td class="p-2">
                        <span class="font-mono">{{ l.compte }}</span>
                        {{ l.compte_libelle }}
                    </td>
                    <td class="p-2 text-muted-foreground">
                        {{ details(l) }}
                        <button
                            v-if="peutVentiler(l)"
                            type="button"
                            class="ml-1 inline-flex items-center gap-1 text-foreground underline underline-offset-4"
                            @click="ouvrirVentilation(l)"
                        >
                            <Split class="size-3.5" />
                            {{
                                l.ventilations.length
                                    ? 'Modifier la ventilation'
                                    : 'Ventiler'
                            }}
                        </button>
                    </td>
                    <td class="p-2 text-right tabular-nums">
                        {{ montant(l.debit) }}
                    </td>
                    <td class="p-2 text-right tabular-nums">
                        {{ montant(l.credit) }}
                    </td>
                </tr>
            </tbody>
            <tfoot class="border-t font-medium">
                <tr>
                    <td class="p-2" colspan="2">Total</td>
                    <td class="p-2 text-right tabular-nums">
                        {{ formatMontant(ecriture.montant) }}
                    </td>
                    <td class="p-2 text-right tabular-nums">
                        {{ formatMontant(ecriture.montant) }}
                    </td>
                </tr>
            </tfoot>
        </table>

        <p class="text-xs text-muted-foreground">
            Saisie par {{ ecriture.auteur ?? '—' }}
            <template v-if="ecriture.validateur">
                · validée par {{ ecriture.validateur }} le {{ dateValidation }}
            </template>
        </p>

        <div v-if="peutModifier" class="flex flex-wrap gap-2">
            <Button v-if="peutValider" :disabled="enCours" @click="valider">
                <CheckCircle2 />Valider
            </Button>
            <Button as-child variant="outline">
                <Link :href="edit(ecriture.id)"><Pencil />Modifier</Link>
            </Button>
            <Button
                variant="ghost"
                class="text-destructive"
                @click="suppression = true"
            >
                <Trash2 />Supprimer
            </Button>
        </div>
        <p
            v-if="peutModifier && !peutValider"
            class="text-xs text-muted-foreground"
        >
            Un comptable doit valider ce brouillard.
        </p>
        <p v-if="peutValider" class="text-xs text-muted-foreground">
            Une fois validée, l'écriture est numérotée et ne peut plus être
            modifiée : seule une contre-passation l'annule.
        </p>

        <div v-if="peutContrePasser || peutSaisir" class="flex flex-wrap gap-2">
            <Button
                v-if="peutContrePasser"
                variant="outline"
                @click="contrePassation = true"
            >
                <Undo2 />Contre-passer
            </Button>
            <Button
                v-if="peutSaisir"
                variant="ghost"
                @click="enregistrementModele = true"
            >
                <BookmarkPlus />Enregistrer comme modèle
            </Button>
        </div>

        <section v-if="historique?.length" class="space-y-2">
            <h3 class="flex items-center gap-2 text-sm font-medium">
                <History class="size-4" />Historique
            </h3>
            <ol class="space-y-1 border-l pl-3 text-sm">
                <li v-for="h in historique" :key="h.id">
                    <span class="font-medium">{{ h.action }}</span>
                    <span class="text-muted-foreground">
                        · {{ h.utilisateur ?? '—' }} ·
                        {{ formatDateHeure(h.le) }}
                    </span>
                </li>
            </ol>
        </section>
    </div>

    <Dialog v-model:open="suppression">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Supprimer ce brouillard ?</DialogTitle>
                <DialogDescription>
                    L'écriture n'a pas été validée : elle sera supprimée
                    définitivement.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="suppression = false">
                    Annuler
                </Button>
                <Button
                    variant="destructive"
                    :disabled="enCours"
                    @click="supprimer"
                >
                    Supprimer
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="contrePassation">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Contre-passer {{ ecriture.numero }}</DialogTitle>
                <DialogDescription>
                    Une écriture inverse (débits et crédits permutés) est créée
                    au brouillard dans le même journal. Vous la validerez
                    ensuite.
                </DialogDescription>
            </DialogHeader>
            <div class="grid gap-2">
                <Label for="date-cp">Date de la contre-passation</Label>
                <Input
                    id="date-cp"
                    v-model="dateContrePassation"
                    type="date"
                    :min="ecriture.date"
                />
                <InputError :message="erreurs.date" />
            </div>
            <DialogFooter>
                <Button :disabled="enCours" @click="contrePasser">
                    Créer la contre-passation
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="ligneVentilee !== null"
        @update:open="(v: boolean) => !v && (ligneVentilee = null)"
    >
        <DialogContent v-if="ligneVentilee">
            <DialogHeader>
                <DialogTitle>
                    Ventilation analytique · {{ ligneVentilee.compte }}
                </DialogTitle>
                <DialogDescription>
                    {{ ligneVentilee.compte_libelle }} ·
                    {{ formatMontant(centimes(ligneVentilee) / 100) }}. La
                    ventilation se corrige à tout moment, même sur une écriture
                    validée : elle ne change ni le compte ni le montant.
                </DialogDescription>
            </DialogHeader>
            <div class="flex flex-col gap-2">
                <VentilationAnalytique
                    id="ventilation"
                    v-model="ventilations"
                    :plans="plansAnalytiques ?? []"
                    :montant="centimes(ligneVentilee)"
                />
            </div>
            <InputError :message="erreurs.ventilations" />
            <DialogFooter>
                <Button :disabled="enCours" @click="ventiler">
                    Enregistrer la ventilation
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="enregistrementModele">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Enregistrer comme modèle</DialogTitle>
                <DialogDescription>
                    Les lignes de cette écriture serviront de modèle. Avec une
                    répétition, chaque échéance (loyer, salaires…) est générée
                    au brouillard.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="ModeleEcritureController.store.form(ecriture.id)"
                class="grid gap-4"
                @success="enregistrementModele = false"
                v-slot="{ errors, processing }"
            >
                <PlanningModeleFields
                    :periodicites="periodicites ?? []"
                    :errors="errors"
                />
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        Enregistrer le modèle
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
