<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import CompteSelect from '@/components/CompteSelect.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMontant } from '@/lib/format';
import { enCentimes } from '@/lib/montant';
import type {
    CompteCompact,
    DocumentVenteSaisie,
    LigneVenteSaisie,
    Option,
    TaxeVente,
} from '@/types';

const props = defineProps<{
    action: { url: string; method: 'post' | 'put' };
    type: 'devis' | 'facture';
    valeurs: DocumentVenteSaisie;
    clients: Option[];
    comptes: CompteCompact[];
    taxes: TaxeVente[];
}>();

const form = useForm({
    ...props.valeurs,
    ...(props.action.method === 'post' ? { type: props.type } : {}),
});

const facture = computed(() => props.type === 'facture');

const optionsTaxes = computed(() =>
    props.taxes.map((t) => ({ value: String(t.id), label: t.libelle })),
);

function ligneVide(): LigneVenteSaisie {
    const modele = form.lignes[form.lignes.length - 1];

    return {
        designation: '',
        quantite: '1',
        prix_unitaire: '',
        taxe_id: modele?.taxe_id ?? null,
        compte_id: modele?.compte_id ?? null,
    };
}

function ajouterLigne() {
    form.lignes.push(ligneVide());
}

function retirerLigne(index: number) {
    form.lignes.splice(index, 1);

    if (form.lignes.length === 0) {
        ajouterLigne();
    }
}

/** Quantité en millièmes : « 2,5 » → 2500. */
function milliemes(saisie: string): number {
    const valeur = saisie.replace(/\s/g, '').replace(',', '.');

    if (!/^\d{1,9}(\.\d{1,3})?$/.test(valeur)) {
        return 0;
    }

    const [entier, decimales = ''] = valeur.split('.');

    return Number(entier) * 1000 + Number(decimales.padEnd(3, '0'));
}

/** Même calcul que le serveur (CalculerTotaux). */
function montantLigne(ligne: LigneVenteSaisie): number {
    return Math.round(
        (milliemes(ligne.quantite) * enCentimes(ligne.prix_unitaire)) / 1000,
    );
}

const totaux = computed(() => {
    const parTaxe = new Map<number, number>();
    let ht = 0;

    for (const ligne of form.lignes) {
        const montant = montantLigne(ligne);
        ht += montant;

        if (ligne.taxe_id) {
            parTaxe.set(
                ligne.taxe_id,
                (parTaxe.get(ligne.taxe_id) ?? 0) + montant,
            );
        }
    }

    const tva = [...parTaxe.entries()].map(([id, base]) => {
        const taxe = props.taxes.find((t) => t.id === id);
        const taux = Number(taxe?.taux ?? 0);

        return {
            libelle: taxe?.libelle ?? 'TVA',
            montant: Math.round((base * taux) / 100 / 100) * 100,
        };
    });
    const totalTva = tva.reduce((s, t) => s + t.montant, 0);

    return { ht, tva, ttc: ht + totalTva };
});

const erreurs = computed(
    () => form.errors as Record<string, string | undefined>,
);

function erreurLigne(index: number, champ: string) {
    return erreurs.value[`lignes.${index}.${champ}`];
}

function enregistrer() {
    form.submit(props.action.method, props.action.url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <form class="grid gap-6 pb-32" @submit.prevent="enregistrer">
        <section class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2 sm:col-span-2">
                <Label for="client">Client</Label>
                <NativeSelect
                    id="client"
                    :model-value="form.tiers_id ? String(form.tiers_id) : ''"
                    :options="clients"
                    placeholder="Choisir un client"
                    @update:model-value="
                        (v) => (form.tiers_id = v ? Number(v) : null)
                    "
                />
                <InputError :message="form.errors.tiers_id" />
            </div>
            <div class="grid gap-2">
                <Label for="date">Date</Label>
                <Input id="date" v-model="form.date" type="date" required />
                <InputError :message="form.errors.date" />
            </div>
            <div class="grid gap-2">
                <Label for="echeance">
                    {{ facture ? 'Échéance de paiement' : "Valable jusqu'au" }}
                </Label>
                <Input id="echeance" v-model="form.date_echeance" type="date" />
                <InputError :message="form.errors.date_echeance" />
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label for="objet">Objet</Label>
                <Input
                    id="objet"
                    v-model="form.objet"
                    maxlength="255"
                    placeholder="Ex. Travaux d'électricité, bâtiment B"
                />
                <InputError :message="form.errors.objet" />
            </div>
        </section>

        <section class="grid gap-3">
            <h2 class="font-medium">Articles et prestations</h2>
            <InputError :message="form.errors.lignes" />

            <div
                v-for="(ligne, i) in form.lignes"
                :key="i"
                class="grid gap-3 rounded-xl border p-3"
            >
                <div class="flex items-start gap-2">
                    <div class="grid flex-1 gap-1">
                        <Label :for="`designation-${i}`" class="sr-only">
                            Désignation
                        </Label>
                        <Input
                            :id="`designation-${i}`"
                            v-model="ligne.designation"
                            maxlength="255"
                            placeholder="Désignation"
                        />
                        <InputError :message="erreurLigne(i, 'designation')" />
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Retirer la ligne"
                        @click="retirerLigne(i)"
                    >
                        <Trash2 />
                    </Button>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="grid gap-1">
                        <Label :for="`quantite-${i}`" class="text-xs">
                            Quantité
                        </Label>
                        <Input
                            :id="`quantite-${i}`"
                            v-model="ligne.quantite"
                            inputmode="decimal"
                            class="text-right"
                        />
                        <InputError :message="erreurLigne(i, 'quantite')" />
                    </div>
                    <div class="grid gap-1">
                        <Label :for="`prix-${i}`" class="text-xs">
                            Prix unitaire HT
                        </Label>
                        <Input
                            :id="`prix-${i}`"
                            v-model="ligne.prix_unitaire"
                            inputmode="decimal"
                            class="text-right"
                        />
                        <InputError
                            :message="erreurLigne(i, 'prix_unitaire')"
                        />
                    </div>
                    <div v-if="taxes.length" class="grid gap-1">
                        <Label :for="`taxe-${i}`" class="text-xs">TVA</Label>
                        <NativeSelect
                            :id="`taxe-${i}`"
                            :model-value="
                                ligne.taxe_id ? String(ligne.taxe_id) : ''
                            "
                            :options="optionsTaxes"
                            placeholder="Sans TVA"
                            @update:model-value="
                                (v) => (ligne.taxe_id = v ? Number(v) : null)
                            "
                        />
                        <InputError :message="erreurLigne(i, 'taxe_id')" />
                    </div>
                    <div class="grid content-start gap-1 text-right">
                        <span class="text-xs text-muted-foreground">
                            Montant HT
                        </span>
                        <span class="py-2 font-medium tabular-nums">
                            {{ formatMontant(montantLigne(ligne) / 100) }}
                        </span>
                    </div>
                </div>

                <div class="grid gap-1">
                    <Label :for="`compte-${i}`" class="text-xs">
                        Compte de produit
                    </Label>
                    <CompteSelect
                        :id="`compte-${i}`"
                        v-model="ligne.compte_id"
                        :comptes="comptes"
                        :invalide="!!erreurLigne(i, 'compte_id')"
                    />
                    <InputError :message="erreurLigne(i, 'compte_id')" />
                </div>
            </div>

            <Button
                type="button"
                variant="outline"
                class="justify-self-start"
                @click="ajouterLigne"
            >
                <Plus />Ajouter une ligne
            </Button>
        </section>

        <section class="grid gap-2">
            <Label for="notes">Conditions et mentions</Label>
            <textarea
                id="notes"
                v-model="form.notes"
                rows="3"
                maxlength="2000"
                placeholder="Ex. Paiement à 30 jours par virement ou mobile money."
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
            />
            <InputError :message="form.errors.notes" />
        </section>

        <div
            class="fixed inset-x-0 bottom-0 z-10 border-t bg-background/95 p-3 backdrop-blur md:static md:rounded-xl md:border"
        >
            <div
                class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3"
            >
                <dl class="grid grid-cols-[auto_auto] gap-x-4 text-sm">
                    <dt class="text-muted-foreground">Total HT</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMontant(totaux.ht / 100) }}
                    </dd>
                    <template v-for="t in totaux.tva" :key="t.libelle">
                        <dt class="text-muted-foreground">{{ t.libelle }}</dt>
                        <dd class="text-right tabular-nums">
                            {{ formatMontant(t.montant / 100) }}
                        </dd>
                    </template>
                    <dt class="font-semibold">Total TTC</dt>
                    <dd class="text-right font-semibold tabular-nums">
                        {{ formatMontant(totaux.ttc / 100) }}
                    </dd>
                </dl>
                <Button type="submit" :disabled="form.processing">
                    Enregistrer
                </Button>
            </div>
        </div>
    </form>
</template>
