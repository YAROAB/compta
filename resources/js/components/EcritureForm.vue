<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Scale, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import CompteSelect from '@/components/CompteSelect.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMontant } from '@/lib/format';
import { enCentimes, montantValide, versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import type {
    CompteCompact,
    EcritureSaisie,
    JournalSaisie,
    LigneSaisie,
    TiersSaisie,
} from '@/types';

const props = defineProps<{
    action: { url: string; method: 'post' | 'put' };
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    creation?: boolean;
}>();

const ligneVide = (compte_id: number | null = null): LigneSaisie => ({
    compte_id,
    tiers_id: null,
    libelle: '',
    debit: '',
    credit: '',
});

const journalParId = (id: number | null) =>
    props.journaux.find((j) => j.id === id) ?? null;

function lignesInitiales(): LigneSaisie[] {
    if (props.valeurs.lignes.length > 0) {
        return props.valeurs.lignes.map((l) => ({ ...l }));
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
}

const totalDebit = computed(() =>
    form.lignes.reduce((s, l) => s + enCentimes(l.debit), 0),
);
const totalCredit = computed(() =>
    form.lignes.reduce((s, l) => s + enCentimes(l.credit), 0),
);
const ecart = computed(() => totalDebit.value - totalCredit.value);
const equilibree = computed(() => ecart.value === 0 && totalDebit.value > 0);

function ajouterLigne() {
    form.lignes.push(ligneVide());
}

function retirerLigne(index: number) {
    form.lignes.splice(index, 1);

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

const erreurs = computed(
    () => form.errors as Record<string, string | undefined>,
);

function erreurLigne(index: number, champ: string) {
    return erreurs.value[`lignes.${index}.${champ}`];
}

function enregistrer(apres = '') {
    form.apres = apres;
    form.submit(props.action.method, props.action.url, {
        preserveScroll: true,
        onSuccess: () => {
            if (apres === 'nouvelle') {
                form.reset();
                form.lignes = lignesInitiales();
            }
        },
    });
}
</script>

<template>
    <form class="grid gap-6 pb-40 md:pb-28" @submit.prevent="enregistrer()">
        <section class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="journal">Journal</Label>
                <NativeSelect
                    id="journal"
                    v-model="journal"
                    :options="optionsJournaux"
                    placeholder="Choisir un journal"
                />
                <InputError :message="form.errors.journal_id" />
            </div>
            <div class="grid gap-2">
                <Label for="date">Date</Label>
                <Input id="date" v-model="form.date" type="date" required />
                <InputError :message="form.errors.date" />
            </div>
            <div class="grid gap-2">
                <Label for="reference">N° de pièce justificative</Label>
                <Input
                    id="reference"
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
                    v-model="form.libelle"
                    placeholder="Ex. Vente comptant boutique"
                    maxlength="255"
                    required
                />
                <InputError :message="form.errors.libelle" />
            </div>
        </section>

        <section class="grid gap-3">
            <div class="flex items-center justify-between">
                <h2 class="font-medium">Lignes</h2>
                <span class="text-sm text-muted-foreground">
                    {{ form.lignes.length }} ligne(s)
                </span>
            </div>

            <div
                v-for="(ligne, i) in form.lignes"
                :key="i"
                class="grid gap-3 rounded-xl border p-3 md:grid-cols-[minmax(0,2fr)_minmax(0,1.2fr)_8rem_8rem_auto] md:items-start md:gap-2 md:p-2"
            >
                <div class="grid gap-1">
                    <Label :for="`compte-${i}`" class="md:sr-only">
                        Compte
                    </Label>
                    <CompteSelect
                        :id="`compte-${i}`"
                        :model-value="ligne.compte_id"
                        :comptes="comptes"
                        :invalide="!!erreurLigne(i, 'compte_id')"
                        @update:model-value="(c) => changerCompte(ligne, c)"
                    />
                    <InputError :message="erreurLigne(i, 'compte_id')" />
                </div>

                <div class="grid gap-1">
                    <Label :for="`tiers-${i}`" class="md:sr-only">
                        {{ optionsTiers(ligne).length ? 'Tiers' : 'Libellé' }}
                    </Label>
                    <NativeSelect
                        v-if="optionsTiers(ligne).length"
                        :id="`tiers-${i}`"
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
                            placeholder="Débit"
                            :class="
                                cn(
                                    'text-right tabular-nums',
                                    !montantValide(ligne.debit) &&
                                        'border-destructive',
                                )
                            "
                            @update:model-value="
                                (v) => saisirMontant(ligne, 'debit', String(v))
                            "
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label :for="`credit-${i}`" class="md:sr-only">
                            Crédit
                        </Label>
                        <Input
                            :id="`credit-${i}`"
                            :model-value="ligne.credit"
                            inputmode="decimal"
                            placeholder="Crédit"
                            :class="
                                cn(
                                    'text-right tabular-nums',
                                    !montantValide(ligne.credit) &&
                                        'border-destructive',
                                )
                            "
                            @update:model-value="
                                (v) => saisirMontant(ligne, 'credit', String(v))
                            "
                        />
                    </div>
                    <InputError
                        class="col-span-2 md:col-span-1"
                        :message="erreurLigne(i, 'debit')"
                    />
                </div>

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
                        type="submit"
                        class="flex-1"
                        :disabled="form.processing || !equilibree"
                    >
                        Enregistrer
                    </Button>
                    <Button
                        v-if="creation"
                        type="button"
                        variant="secondary"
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
</template>
