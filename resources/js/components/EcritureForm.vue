<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { router, useForm } from '@inertiajs/vue3';
import { Lightbulb, Plus, Scale, Trash2, TriangleAlert, X } from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import CompteSelect from '@/components/CompteSelect.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import VentilationAnalytique from '@/components/VentilationAnalytique.vue';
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
import { useInfobulles } from '@/composables/useInfobulles';
import {
    calculerTva,
    controler,
    prefixesSuggeres,
    regles,
    sensProbable,
} from '@/lib/assistance';
import { calculer, estCalcul } from '@/lib/calcul';
import { formatMontant } from '@/lib/format';
import { enCentimes, montantValide, versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import type {
    CompteCompact,
    EcritureSaisie,
    JournalSaisie,
    LigneSaisie,
    PlanAnalytiqueSaisie,
    ProjetSaisie,
    TaxeSaisie,
    TiersSaisie,
} from '@/types';

const props = defineProps<{
    action: { url: string; method: 'post' | 'put' };
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets?: ProjetSaisie[];
    plansAnalytiques?: PlanAnalytiqueSaisie[];
    creation?: boolean;
    pieceId?: number | null;
    /** Page où revenir quand on abandonne la saisie. */
    retour?: NonNullable<InertiaLinkProps['href']>;
}>();

let compteur = 0;
const nouvelleCle = () => `l${++compteur}`;

const ligneVide = (compte_id: number | null = null): LigneSaisie => ({
    cle: nouvelleCle(),
    source: null,
    compte_id,
    tiers_id: null,
    taxe_id: null,
    base_taxe: '',
    projet_id: null,
    ligne_budgetaire_id: null,
    ventilations: [],
    libelle: '',
    debit: '',
    credit: '',
});

const journalParId = (id: number | null) =>
    props.journaux.find((j) => j.id === id) ?? null;

/**
 * Une section seule sur son plan suit le montant de la ligne : son montant
 * reste vide, le serveur lui donne toute la ligne.
 */
function ventilationsInitiales(ligne: LigneSaisie) {
    const ventilations = ligne.ventilations ?? [];
    const planDe = (section: number) =>
        (props.plansAnalytiques ?? []).find((p) =>
            p.sections.some((s) => s.id === section),
        )?.id;

    return ventilations.map((v) => ({
        ...v,
        montant:
            ventilations.filter(
                (w) => planDe(w.section_id) === planDe(v.section_id),
            ).length === 1
                ? ''
                : v.montant,
    }));
}

function lignesInitiales(): LigneSaisie[] {
    if (props.valeurs.lignes.length > 0) {
        return props.valeurs.lignes.map((l) => ({
            ...l,
            ventilations: ventilationsInitiales(l),
            cle: nouvelleCle(),
            source: null,
        }));
    }

    // Journal de banque ou de caisse : la première ligne porte son compte.
    return [
        ligneVide(journalParId(props.valeurs.journal_id)?.compte_id ?? null),
        ligneVide(),
    ];
}

const form = useForm({
    ...props.valeurs,
    lignes: lignesInitiales(),
    piece_id: props.pieceId ?? null,
    apres: '',
});

const optionsJournaux = computed(() =>
    props.journaux.map((j) => ({
        value: String(j.id),
        label: `${j.code} · ${j.libelle}`,
    })),
);

const journal = computed({
    get: () => (form.journal_id ? String(form.journal_id) : ''),
    set: (valeur: string) => {
        const precedent = journalParId(form.journal_id);
        form.journal_id = valeur ? Number(valeur) : null;
        const nouveau = journalParId(form.journal_id);

        // Change le compte de trésorerie de la première ligne s'il venait
        // du journal précédent.
        const premiere = form.lignes[0];

        if (
            premiere &&
            nouveau?.compte_id &&
            (premiere.compte_id === null ||
                premiere.compte_id === precedent?.compte_id)
        ) {
            premiere.compte_id = nouveau.compte_id;
        }
    },
});

const tiersParCompte = computed(() => {
    const groupes = new Map<number, TiersSaisie[]>();

    for (const t of props.tiers) {
        groupes.set(t.compte_id, [...(groupes.get(t.compte_id) ?? []), t]);
    }

    return groupes;
});

function optionsTiers(ligne: LigneSaisie) {
    return (tiersParCompte.value.get(ligne.compte_id ?? 0) ?? []).map((t) => ({
        value: String(t.id),
        label: `${t.code} · ${t.nom}`,
    }));
}

function choisirTiers(ligne: LigneSaisie, valeur: string) {
    ligne.tiers_id = valeur ? Number(valeur) : null;
}

function changerCompte(ligne: LigneSaisie, compte: number | null) {
    ligne.compte_id = compte;

    if (
        ligne.tiers_id &&
        !props.tiers.some(
            (t) => t.id === ligne.tiers_id && t.compte_id === compte,
        )
    ) {
        ligne.tiers_id = null;
    }

    if (!ventilable(ligne)) {
        ligne.ventilations = [];
    }

    form.lignes.filter((l) => l.source === ligne.cle).forEach(synchroniserTva);
}

const totalDebit = computed(() =>
    form.lignes.reduce((s, l) => s + enCentimes(l.debit), 0),
);
const totalCredit = computed(() =>
    form.lignes.reduce((s, l) => s + enCentimes(l.credit), 0),
);
const ecart = computed(() => totalDebit.value - totalCredit.value);
const equilibree = computed(() => ecart.value === 0 && totalDebit.value > 0);

/* ---------- Projets ---------- */

const optionsImputation = computed(() =>
    (props.projets ?? []).flatMap((p) => [
        { value: `p${p.id}`, label: `${p.code} · ${p.intitule}` },
        ...p.lignes.map((l) => ({
            value: `l${l.id}`,
            label: `${p.code} / ${l.code} · ${l.libelle}`,
        })),
    ]),
);

function imputation(ligne: LigneSaisie) {
    if (ligne.ligne_budgetaire_id) {
        return `l${ligne.ligne_budgetaire_id}`;
    }

    return ligne.projet_id ? `p${ligne.projet_id}` : '';
}

function imputer(ligne: LigneSaisie, valeur: string) {
    const id = Number(valeur.slice(1));

    if (valeur.startsWith('l')) {
        ligne.ligne_budgetaire_id = id;
        ligne.projet_id =
            (props.projets ?? []).find((p) => p.lignes.some((l) => l.id === id))
                ?.id ?? null;
    } else {
        ligne.ligne_budgetaire_id = null;
        ligne.projet_id = valeur ? id : null;
    }
}

/* ---------- Analytique ---------- */

/** Charge ou produit (classes 6 à 8), dans un dossier qui a des sections. */
function ventilable(ligne: LigneSaisie) {
    const numero = numeroParId.value.get(ligne.compte_id ?? 0) ?? '';

    return (
        (props.plansAnalytiques ?? []).length > 0 &&
        ['6', '7', '8'].includes(numero[0] ?? '')
    );
}

/* ---------- TVA ---------- */

const numeroParId = computed(
    () => new Map(props.comptes.map(([id, numero]) => [id, numero])),
);
const taxeParId = (id: number | null | undefined) =>
    props.taxes.find((t) => t.id === id) ?? null;

/** Compte de charge, de produit ou d'immobilisation : TVA possible. */
function soumisATva(ligne: LigneSaisie) {
    const numero = numeroParId.value.get(ligne.compte_id ?? 0) ?? '';

    return (
        props.taxes.length > 0 &&
        ['2', '6', '7'].includes(numero[0] ?? '') &&
        !ligne.taxe_id &&
        !form.lignes.some((l) => l.source === ligne.cle)
    );
}

/** Codes en vigueur à la date de l'écriture. */
const optionsTaxes = computed(() =>
    props.taxes
        .filter(
            (t) =>
                (!t.date_debut || !form.date || t.date_debut <= form.date) &&
                (!t.date_fin || !form.date || t.date_fin >= form.date),
        )
        .map((t) => ({ value: String(t.id), label: t.libelle })),
);

function synchroniserTva(tva: LigneSaisie) {
    const ht = form.lignes.find((l) => l.cle === tva.source);
    const taxe = taxeParId(tva.taxe_id);

    if (!ht || !taxe) {
        return;
    }

    // La ligne d'origine n'est plus un montant hors taxe (compte changé
    // pour un tiers, par exemple) : la TVA redevient une ligne libre.
    if (
        !['2', '6', '7'].includes(
            (numeroParId.value.get(ht.compte_id ?? 0) ?? '')[0] ?? '',
        )
    ) {
        tva.source = null;

        return;
    }

    const auCredit = ht.credit.trim() !== '';
    const base = enCentimes(auCredit ? ht.credit : ht.debit);
    const montant = versSaisie(calculerTva(base, taxe.taux));
    // Le journal dit s'il s'agit d'un achat ou d'une vente (un avoir met la
    // TVA de l'autre côté sans changer de compte) ; sinon, le côté décide.
    const type = journalParId(form.journal_id)?.type;
    const collectee = type === 'ventes' || (type !== 'achats' && auCredit);
    const compte = collectee
        ? taxe.compte_collecte_id
        : taxe.compte_deductible_id;

    tva.base_taxe = versSaisie(base);
    tva.compte_id = compte;
    tva.debit = auCredit ? '' : montant;
    tva.credit = auCredit ? montant : '';
}

function ajouterTva(index: number, valeur: string) {
    const taxe = taxeParId(Number(valeur));
    const ht = form.lignes[index];

    if (!taxe || !ht) {
        return;
    }

    // Opération exonérée : le code se porte sur la ligne hors taxe.
    if (taxe.exoneree) {
        ht.taxe_id = taxe.id;
        ht.base_taxe = ht.credit.trim() !== '' ? ht.credit : ht.debit;

        return;
    }

    form.lignes.splice(index + 1, 0, {
        ...ligneVide(),
        source: ht.cle,
        taxe_id: taxe.id,
    });
    synchroniserTva(form.lignes[index + 1]);
}

function detacherTva(ligne: LigneSaisie) {
    ligne.taxe_id = null;
    ligne.base_taxe = '';
    ligne.source = null;
}

// Une ligne de TVA suit le montant hors taxe de sa ligne d'origine ; une
// ligne exonérée garde son montant pour base.
watch(
    () => form.lignes.map((l) => [l.cle, l.debit, l.credit].join('|')),
    () => {
        form.lignes.filter((l) => l.source).forEach(synchroniserTva);
        form.lignes
            .filter((l) => !l.source && taxeParId(l.taxe_id)?.exoneree)
            .forEach((l) => {
                l.base_taxe = l.credit.trim() !== '' ? l.credit : l.debit;
            });
    },
);

/* ---------- Assistance à la saisie ---------- */

const { actives: aideActive } = useInfobulles();

const typeJournal = computed(() => journalParId(form.journal_id)?.type ?? '');
const conseil = computed(() => regles[typeJournal.value]?.conseil ?? null);

const avertissements = computed(() =>
    controler({
        typeJournal: typeJournal.value,
        date: form.date,
        lignes: form.lignes,
        numeros: numeroParId.value,
        taxes: props.taxes,
        tiers: props.tiers,
    }),
);

const avertissementsGeneraux = computed(() =>
    avertissements.value.filter((a) => a.ligne === null),
);

function avertissementsLigne(index: number) {
    return avertissements.value.filter((a) => a.ligne === index);
}

function comptesSuggeres(ligne: LigneSaisie) {
    return prefixesSuggeres(
        typeJournal.value,
        sensProbable(ligne, ecart.value),
    );
}

function ajouterLigne() {
    form.lignes.push(ligneVide());
}

function retirerLigne(index: number) {
    const [retiree] = form.lignes.splice(index, 1);
    form.lignes = form.lignes.filter(
        (l) => !retiree?.cle || l.source !== retiree.cle,
    );

    if (form.lignes.length < 2) {
        ajouterLigne();
    }
}

/**
 * Reporte l'écart sur la dernière ligne sans montant, ou sur une nouvelle.
 */
function equilibrer() {
    if (ecart.value === 0) {
        return;
    }

    let cible = [...form.lignes]
        .reverse()
        .find((l) => l.debit.trim() === '' && l.credit.trim() === '');

    if (!cible) {
        // Reprendre la ligne depuis le formulaire : c'est elle qui est réactive.
        form.lignes.push(ligneVide());
        cible = form.lignes[form.lignes.length - 1];
    }

    if (ecart.value > 0) {
        cible.credit = versSaisie(ecart.value);
    } else {
        cible.debit = versSaisie(-ecart.value);
    }
}

/** Saisir au débit vide le crédit de la ligne, et inversement. */
function saisirMontant(
    ligne: LigneSaisie,
    sens: 'debit' | 'credit',
    valeur: string,
) {
    ligne[sens] = valeur;

    if (valeur.trim() !== '') {
        ligne[sens === 'debit' ? 'credit' : 'debit'] = '';
    }
}

/* ---------- Calcul dans les cases de montant ---------- */

/** Résultat d'un calcul en cours de saisie (« 100000*1,19 »), en centimes. */
function apercuCalcul(valeur: string) {
    return estCalcul(valeur) ? calculer(valeur) : null;
}

/** Remplace le calcul par son résultat ; un calcul illisible reste tel quel. */
function resoudre(ligne: LigneSaisie, sens: 'debit' | 'credit') {
    const resultat = apercuCalcul(ligne[sens]);

    if (resultat !== null) {
        ligne[sens] = versSaisie(resultat);
    }
}

const montantRefuse = (valeur: string) =>
    estCalcul(valeur) ? calculer(valeur) === null : !montantValide(valeur);

const erreurs = computed(
    () => form.errors as Record<string, string | undefined>,
);

function erreurLigne(index: number, champ: string) {
    return erreurs.value[`lignes.${index}.${champ}`];
}

/* ---------- Saisie au clavier, en grille ---------- */

const formulaire = ref<HTMLFormElement | null>(null);

const sansMontant = (ligne: LigneSaisie) =>
    ligne.debit.trim() === '' && ligne.credit.trim() === '';

/**
 * Montant qui équilibrerait l'écriture, proposé en filigrane dans les
 * lignes sans montant : Entrée l'accepte.
 */
function solde(ligne: LigneSaisie, sens: 'debit' | 'credit') {
    if (!sansMontant(ligne) || ecart.value === 0) {
        return null;
    }

    return (ecart.value > 0 ? 'credit' : 'debit') === sens
        ? Math.abs(ecart.value)
        : null;
}

function viser(cible: Element | null | undefined) {
    if (cible instanceof HTMLElement) {
        cible.focus();

        if (cible instanceof HTMLInputElement) {
            cible.select();
        }
    }
}

function champ(nom: string, index: number) {
    return formulaire.value?.querySelector(`#${nom}-${index}`);
}

/** Après un montant : ligne suivante, nouvelle ligne, ou enregistrement. */
async function apresMontant(index: number) {
    if (index < form.lignes.length - 1) {
        viser(champ('compte', index + 1));

        return;
    }

    if (equilibree.value) {
        // Le bouton n'est activé qu'une fois l'écran mis à jour.
        await nextTick();
        viser(formulaire.value?.querySelector('[data-enregistrer]'));

        return;
    }

    ajouterLigne();
    await nextTick();
    viser(champ('compte', index + 1));
}

/**
 * Entrée passe au champ suivant, comme dans une grille de saisie ;
 * Ctrl+Entrée enregistre.
 */
function clavier(evenement: KeyboardEvent) {
    if (evenement.key !== 'Enter') {
        return;
    }

    if (evenement.ctrlKey || evenement.metaKey) {
        evenement.preventDefault();

        // Un calcul encore affiché dans la case est d'abord résolu.
        const actif = evenement.target as HTMLElement;
        const enCours = form.lignes[Number(actif.dataset?.ligne)];
        const cote = actif.dataset?.saisie;

        if (enCours && (cote === 'debit' || cote === 'credit')) {
            resoudre(enCours, cote);
        }

        if (equilibree.value && !form.processing) {
            enregistrer(props.creation ? 'nouvelle' : '');
        }

        return;
    }

    const cible = evenement.target as HTMLElement;

    if (cible.dataset.saisie === undefined) {
        return;
    }

    evenement.preventDefault();

    const sens = cible.dataset.saisie;
    const index = Number(cible.dataset.ligne);
    const ligne = form.lignes[index];

    if (ligne && (sens === 'debit' || sens === 'credit')) {
        resoudre(ligne, sens);

        const propose = solde(ligne, sens);

        if (propose) {
            ligne[sens] = versSaisie(propose);
        }

        if (sens === 'debit' && ligne.debit.trim() === '') {
            viser(champ('credit', index));
        } else {
            void apresMontant(index);
        }

        return;
    }

    const champs = [
        ...(formulaire.value?.querySelectorAll('[data-saisie]') ?? []),
    ];

    viser(champs[champs.indexOf(cible) + 1]);
}

// Sur ordinateur, la saisie commence sans la souris.
onMounted(() => {
    if (props.creation && window.matchMedia('(min-width: 768px)').matches) {
        viser(formulaire.value?.querySelector('#reference'));
    }
});

/* ---------- Abandon ---------- */

const abandon = ref(false);

function quitter() {
    if (props.retour) {
        router.visit(props.retour);
    }
}

/** Rien n'est enregistré tant qu'on n'a pas cliqué sur « Enregistrer ». */
function abandonner() {
    if (form.isDirty) {
        abandon.value = true;
    } else {
        quitter();
    }
}

function enregistrer(apres = '') {
    form.apres = apres;
    form.submit(props.action.method, props.action.url, {
        preserveScroll: true,
        onSuccess: () => {
            if (apres === 'nouvelle') {
                form.reset();
                form.lignes = lignesInitiales();
                form.piece_id = null;
            }
        },
    });
}
</script>

<template>
    <form
        ref="formulaire"
        class="grid gap-6 pb-40 md:pb-28"
        @submit.prevent="enregistrer()"
        @keydown="clavier"
    >
        <section class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="journal">Journal</Label>
                <NativeSelect
                    id="journal"
                    data-saisie
                    v-model="journal"
                    :options="optionsJournaux"
                    placeholder="Choisir un journal"
                />
                <InputError :message="form.errors.journal_id" />
            </div>
            <div class="grid gap-2">
                <Label for="date">Date</Label>
                <Input
                    id="date"
                    v-model="form.date"
                    type="date"
                    required
                    data-saisie
                />
                <InputError :message="form.errors.date" />
            </div>
            <div class="grid gap-2">
                <Label for="reference">N° de pièce justificative</Label>
                <Input
                    id="reference"
                    data-saisie
                    v-model="form.reference"
                    placeholder="Facture, reçu, chèque…"
                    maxlength="50"
                />
                <InputError :message="form.errors.reference" />
            </div>
            <div class="grid gap-2">
                <Label for="libelle">Libellé</Label>
                <Input
                    id="libelle"
                    data-saisie
                    v-model="form.libelle"
                    placeholder="Ex. Vente comptant boutique"
                    maxlength="255"
                    required
                />
                <InputError :message="form.errors.libelle" />
            </div>
        </section>

        <p
            v-if="conseil && aideActive"
            class="flex gap-2 rounded-xl bg-muted px-3 py-2 text-sm text-muted-foreground"
        >
            <Lightbulb class="mt-0.5 size-4 shrink-0" />
            <span>{{ conseil }}</span>
        </p>

        <section class="grid gap-3">
            <div class="flex items-center justify-between">
                <h2 class="font-medium">Lignes</h2>
                <span class="text-sm text-muted-foreground">
                    {{ form.lignes.length }} ligne(s)
                </span>
            </div>

            <div class="grid gap-3 md:gap-0 md:rounded-xl md:border">
                <div
                    class="hidden gap-2 rounded-t-xl border-b bg-muted/50 px-2 py-2 text-xs font-medium text-muted-foreground md:grid md:grid-cols-[1.5rem_minmax(0,2fr)_minmax(0,1.2fr)_8rem_8rem_9.5rem]"
                >
                    <span class="text-center">N°</span>
                    <span class="px-3">Compte</span>
                    <span class="px-3">Tiers ou libellé</span>
                    <span class="px-3 text-right">Débit</span>
                    <span class="px-3 text-right">Crédit</span>
                    <span></span>
                </div>
                <div
                    v-for="(ligne, i) in form.lignes"
                    :key="i"
                    class="grid gap-3 rounded-xl border p-3 md:grid-cols-[1.5rem_minmax(0,2fr)_minmax(0,1.2fr)_8rem_8rem_9.5rem] md:items-start md:gap-2 md:rounded-none md:border-0 md:border-b md:p-2 md:last:border-b-0"
                >
                    <span
                        class="hidden pt-2 text-center text-xs text-muted-foreground tabular-nums md:block"
                    >
                        {{ i + 1 }}
                    </span>
                    <div class="grid gap-1">
                        <Label :for="`compte-${i}`" class="md:sr-only">
                            Compte
                        </Label>
                        <CompteSelect
                            :id="`compte-${i}`"
                            :model-value="ligne.compte_id"
                            :comptes="comptes"
                            :invalide="!!erreurLigne(i, 'compte_id')"
                            :suggeres="comptesSuggeres(ligne)"
                            @update:model-value="(c) => changerCompte(ligne, c)"
                        />
                        <p
                            v-if="ligne.taxe_id"
                            class="flex items-center gap-2 text-xs text-muted-foreground"
                        >
                            {{ taxeParId(ligne.taxe_id)?.libelle ?? 'TVA' }} ·
                            base
                            {{ ligne.base_taxe }}
                            <button
                                type="button"
                                class="underline"
                                @click="detacherTva(ligne)"
                            >
                                détacher
                            </button>
                        </p>
                        <InputError :message="erreurLigne(i, 'compte_id')" />
                        <InputError :message="erreurLigne(i, 'taxe_id')" />
                    </div>

                    <div class="grid gap-1">
                        <Label :for="`tiers-${i}`" class="md:sr-only">
                            {{
                                optionsTiers(ligne).length ? 'Tiers' : 'Libellé'
                            }}
                        </Label>
                        <NativeSelect
                            v-if="optionsTiers(ligne).length"
                            :id="`tiers-${i}`"
                            data-saisie
                            :model-value="
                                ligne.tiers_id ? String(ligne.tiers_id) : ''
                            "
                            :options="optionsTiers(ligne)"
                            placeholder="Tiers (facultatif)"
                            @update:model-value="(v) => choisirTiers(ligne, v)"
                        />
                        <Input
                            v-else
                            :id="`tiers-${i}`"
                            v-model="ligne.libelle"
                            data-saisie
                            :placeholder="form.libelle || 'Libellé de la ligne'"
                            maxlength="255"
                        />
                        <InputError :message="erreurLigne(i, 'tiers_id')" />
                    </div>

                    <div class="grid grid-cols-2 gap-2 md:contents">
                        <div class="grid gap-1">
                            <Label :for="`debit-${i}`" class="md:sr-only">
                                Débit
                            </Label>
                            <Input
                                :id="`debit-${i}`"
                                :model-value="ligne.debit"
                                inputmode="decimal"
                                data-saisie="debit"
                                :data-ligne="i"
                                :placeholder="
                                    solde(ligne, 'debit')
                                        ? formatMontant(
                                              solde(ligne, 'debit')! / 100,
                                          )
                                        : 'Débit'
                                "
                                :class="
                                    cn(
                                        'text-right tabular-nums',
                                        montantRefuse(ligne.debit) &&
                                            'border-destructive',
                                    )
                                "
                                @update:model-value="
                                    (v) =>
                                        saisirMontant(ligne, 'debit', String(v))
                                "
                                @blur="resoudre(ligne, 'debit')"
                            />
                            <p
                                v-if="apercuCalcul(ligne.debit) !== null"
                                class="text-right text-xs text-muted-foreground tabular-nums"
                            >
                                =
                                {{
                                    formatMontant(
                                        apercuCalcul(ligne.debit)! / 100,
                                    )
                                }}
                            </p>
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`credit-${i}`" class="md:sr-only">
                                Crédit
                            </Label>
                            <Input
                                :id="`credit-${i}`"
                                :model-value="ligne.credit"
                                inputmode="decimal"
                                data-saisie="credit"
                                :data-ligne="i"
                                :placeholder="
                                    solde(ligne, 'credit')
                                        ? formatMontant(
                                              solde(ligne, 'credit')! / 100,
                                          )
                                        : 'Crédit'
                                "
                                :class="
                                    cn(
                                        'text-right tabular-nums',
                                        montantRefuse(ligne.credit) &&
                                            'border-destructive',
                                    )
                                "
                                @update:model-value="
                                    (v) =>
                                        saisirMontant(
                                            ligne,
                                            'credit',
                                            String(v),
                                        )
                                "
                                @blur="resoudre(ligne, 'credit')"
                            />
                            <p
                                v-if="apercuCalcul(ligne.credit) !== null"
                                class="text-right text-xs text-muted-foreground tabular-nums"
                            >
                                =
                                {{
                                    formatMontant(
                                        apercuCalcul(ligne.credit)! / 100,
                                    )
                                }}
                            </p>
                        </div>
                        <InputError
                            class="col-span-2 md:col-span-1"
                            :message="erreurLigne(i, 'debit')"
                        />
                    </div>

                    <div
                        v-if="optionsImputation.length || ventilable(ligne)"
                        class="grid gap-1 md:col-span-4 md:col-start-2 md:row-start-2"
                    >
                        <div class="flex flex-wrap items-start gap-2">
                            <div
                                v-if="optionsImputation.length"
                                class="min-w-44 flex-1"
                            >
                                <Label :for="`projet-${i}`" class="sr-only"
                                    >Projet</Label
                                >
                                <NativeSelect
                                    :id="`projet-${i}`"
                                    :model-value="imputation(ligne)"
                                    :options="optionsImputation"
                                    placeholder="Projet / ligne budgétaire (facultatif)"
                                    class="h-8 text-sm"
                                    @update:model-value="
                                        (v) => imputer(ligne, v)
                                    "
                                />
                            </div>
                            <VentilationAnalytique
                                v-if="ventilable(ligne)"
                                :id="`analytique-${i}`"
                                :plans="plansAnalytiques ?? []"
                                :model-value="ligne.ventilations ?? []"
                                :montant="
                                    enCentimes(ligne.debit) +
                                    enCentimes(ligne.credit)
                                "
                                @update:model-value="
                                    (v) => (ligne.ventilations = v)
                                "
                            />
                        </div>
                        <InputError :message="erreurLigne(i, 'projet_id')" />
                        <InputError :message="erreurLigne(i, 'ventilations')" />
                    </div>

                    <div class="flex items-center justify-end gap-1">
                        <NativeSelect
                            v-if="soumisATva(ligne)"
                            model-value=""
                            :options="optionsTaxes"
                            placeholder="+ TVA"
                            class="h-8 w-28 text-sm"
                            :aria-label="`Ajouter la TVA à la ligne ${i + 1}`"
                            @update:model-value="(v) => ajouterTva(i, v)"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="justify-self-end text-muted-foreground"
                            :aria-label="`Retirer la ligne ${i + 1}`"
                            @click="retirerLigne(i)"
                        >
                            <Trash2 /><span class="md:sr-only">Retirer</span>
                        </Button>
                    </div>

                    <ul
                        v-if="avertissementsLigne(i).length"
                        class="grid gap-1 md:col-span-5 md:col-start-2"
                    >
                        <li
                            v-for="a in avertissementsLigne(i)"
                            :key="a.message"
                            class="flex flex-wrap items-start gap-x-2 gap-y-1 text-sm text-amber-700 dark:text-amber-400"
                        >
                            <TriangleAlert class="mt-0.5 size-4 shrink-0" />
                            <span class="min-w-0 flex-1">{{ a.message }}</span>
                            <button
                                v-if="a.correction"
                                type="button"
                                class="font-medium underline underline-offset-4"
                                @click="a.correction.appliquer(form.lignes)"
                            >
                                {{ a.correction.libelle }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <ul v-if="avertissementsGeneraux.length" class="grid gap-1">
                <li
                    v-for="a in avertissementsGeneraux"
                    :key="a.message"
                    class="flex flex-wrap items-start gap-x-2 gap-y-1 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300"
                >
                    <TriangleAlert class="mt-0.5 size-4 shrink-0" />
                    <span class="min-w-0 flex-1">{{ a.message }}</span>
                    <button
                        v-if="a.correction"
                        type="button"
                        class="font-medium underline underline-offset-4"
                        @click="a.correction.appliquer(form.lignes)"
                    >
                        {{ a.correction.libelle }}
                    </button>
                </li>
            </ul>

            <InputError :message="form.errors.lignes" />

            <div class="flex flex-wrap gap-2">
                <Button type="button" variant="outline" @click="ajouterLigne">
                    <Plus />Ajouter une ligne
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="ecart === 0"
                    @click="equilibrer"
                >
                    <Scale />Équilibrer
                </Button>
            </div>

            <p class="hidden text-xs text-muted-foreground md:block">
                <kbd class="rounded border bg-muted px-1 font-sans">Entrée</kbd>
                passe au champ suivant et accepte le montant proposé en gris ·
                un calcul se tape dans la case :
                <kbd class="rounded border bg-muted px-1 font-sans"
                    >100000*1,19</kbd
                >
                ·
                <kbd class="rounded border bg-muted px-1 font-sans"
                    >Ctrl + Entrée</kbd
                >
                enregistre{{
                    creation ? ' et ouvre une nouvelle écriture' : ''
                }}
            </p>
        </section>

        <div
            class="fixed inset-x-0 bottom-0 z-20 border-t bg-background/95 p-3 backdrop-blur md:sticky md:-mx-4 md:rounded-b-xl"
        >
            <div class="mx-auto grid max-w-4xl gap-2">
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Débit</dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatMontant(totalDebit / 100) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Crédit</dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatMontant(totalCredit / 100) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Écart</dt>
                        <dd
                            :class="
                                cn(
                                    'font-medium tabular-nums',
                                    equilibree
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : ecart !== 0 && 'text-destructive',
                                )
                            "
                        >
                            {{
                                equilibree
                                    ? 'Équilibrée'
                                    : formatMontant(Math.abs(ecart) / 100)
                            }}
                        </dd>
                    </div>
                </dl>
                <div class="flex gap-2">
                    <Button
                        v-if="retour"
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="abandonner"
                    >
                        <X /><span class="max-sm:sr-only">Abandonner</span>
                    </Button>
                    <Button
                        type="submit"
                        :data-enregistrer="creation ? undefined : ''"
                        class="flex-1"
                        :disabled="form.processing || !equilibree"
                    >
                        Enregistrer
                    </Button>
                    <Button
                        v-if="creation"
                        type="button"
                        variant="secondary"
                        data-enregistrer
                        class="flex-1"
                        :disabled="form.processing || !equilibree"
                        @click="enregistrer('nouvelle')"
                    >
                        Enregistrer et nouvelle
                    </Button>
                </div>
            </div>
        </div>
    </form>

    <Dialog v-model:open="abandon">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Abandonner cette saisie ?</DialogTitle>
                <DialogDescription>
                    {{
                        creation
                            ? "Rien n'a été enregistré : ce que vous avez saisi sera perdu."
                            : 'Vos modifications ne seront pas enregistrées.'
                    }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="abandon = false">
                    Continuer la saisie
                </Button>
                <Button variant="destructive" @click="quitter">
                    Abandonner
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
