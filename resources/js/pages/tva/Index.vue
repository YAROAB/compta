<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { FileCheck2, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import TvaController from '@/actions/App/Http/Controllers/Comptabilite/TvaController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { show } from '@/routes/ecritures';
import { edit as modifierOrganisation } from '@/routes/organisations';
import { index } from '@/routes/tva';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'TVA', href: index() }],
    },
});

type SoldeCompte = {
    compte_id: number;
    numero: string;
    libelle: string;
    montant: number;
};

type Taxe = {
    id: number;
    code: string;
    libelle: string;
    taux: string;
    categorie: 'normal' | 'reduit' | 'exonere';
    date_debut: string | null;
    date_fin: string | null;
    reference_legale: string | null;
    compte_collecte_id: number | null;
    compte_deductible_id: number | null;
    comptes: string;
    actif: boolean;
};

const categories = [
    { value: 'normal', label: 'Taux normal' },
    { value: 'reduit', label: 'Taux réduit' },
    { value: 'exonere', label: 'Exonéré (0 %)' },
];

const props = defineProps<{
    assujetti: boolean;
    periodes: Option[];
    periode: { id: number; date_debut: string; date_fin: string } | null;
    declaration: {
        collectee: SoldeCompte[];
        deductible: SoldeCompte[];
        par_taux: {
            code: string;
            libelle: string;
            taux: string;
            base: number;
            montant: number;
        }[];
        exonerees: {
            code: string;
            libelle: string;
            reference_legale: string | null;
            ventes: number;
            achats: number;
        }[];
        total_collectee: number;
        total_deductible: number;
        credit_anterieur: number;
        a_payer: number;
        credit_a_reporter: number;
        non_ventile: number;
    } | null;
    liquidation: {
        id: number;
        numero: string | null;
        statut: 'brouillard' | 'validee';
    } | null;
    taxes: Taxe[];
    comptesCollecte: Option[];
    comptesDeductible: Option[];
    peutSaisir: boolean;
    peutParametrer: boolean;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);
const erreurs = computed(() => page.props.errors as Record<string, string>);

const { appliquer } = useFiltres(index().url);

const enCours = ref(false);

function liquider() {
    if (props.periode) {
        router.post(
            TvaController.liquider(props.periode.id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => (enCours.value = true),
                onFinish: () => (enCours.value = false),
            },
        );
    }
}

const edition = ref<Taxe | 'nouvelle' | null>(null);
const taxeEditee = computed(() =>
    edition.value && edition.value !== 'nouvelle' ? edition.value : null,
);
const action = computed(() =>
    taxeEditee.value
        ? TvaController.updateTaxe.form(taxeEditee.value.id)
        : TvaController.storeTaxe.form(),
);

const defaut = (options: Option[], prefixe: string) =>
    options.find((o) => o.label.startsWith(prefixe))?.value ?? null;
</script>

<template>
    <Head title="TVA" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
            aide="tva"
            title="TVA"
            description="Déclaration mensuelle calculée sur les écritures validées."
        />

        <p
            v-if="!assujetti"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Cette organisation n'est pas assujettie à la TVA.
            <Link
                v-if="organisation"
                :href="modifierOrganisation(organisation.id)"
                class="underline"
            >
                Modifier ce paramètre
            </Link>
        </p>

        <template v-else>
            <NativeSelect
                v-if="periodes.length"
                aria-label="Mois"
                :model-value="periode ? String(periode.id) : ''"
                :options="periodes"
                @update:model-value="(v) => appliquer({ periode: v })"
            />
            <p
                v-else
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Créez d'abord un exercice.
            </p>

            <template v-if="declaration && periode">
                <section class="rounded-xl border">
                    <h2
                        class="border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                    >
                        TVA facturée
                    </h2>
                    <table class="w-full text-sm tabular-nums">
                        <thead class="text-muted-foreground">
                            <tr>
                                <th class="p-2 text-left font-normal">Taux</th>
                                <th class="p-2 text-right font-normal">
                                    Base HT
                                </th>
                                <th class="p-2 text-right font-normal">TVA</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="t in declaration.par_taux" :key="t.code">
                                <td class="p-2">{{ t.libelle }}</td>
                                <td class="p-2 text-right">
                                    {{ formatMontant(t.base) }}
                                </td>
                                <td class="p-2 text-right">
                                    {{ formatMontant(t.montant) }}
                                </td>
                            </tr>
                            <tr v-if="declaration.non_ventile">
                                <td
                                    class="p-2 text-muted-foreground"
                                    colspan="2"
                                >
                                    Saisie sans code TVA
                                </td>
                                <td class="p-2 text-right">
                                    {{ formatMontant(declaration.non_ventile) }}
                                </td>
                            </tr>
                            <tr class="font-medium">
                                <td class="p-2" colspan="2">Total</td>
                                <td class="p-2 text-right">
                                    {{
                                        formatMontant(
                                            declaration.total_collectee,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <section
                    v-if="declaration.exonerees.length"
                    class="rounded-xl border"
                >
                    <h2
                        class="border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                    >
                        Opérations exonérées
                    </h2>
                    <table class="w-full text-sm tabular-nums">
                        <thead class="text-muted-foreground">
                            <tr>
                                <th class="p-2 text-left font-normal">Code</th>
                                <th class="p-2 text-right font-normal">
                                    Ventes
                                </th>
                                <th class="p-2 text-right font-normal">
                                    Achats
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="t in declaration.exonerees"
                                :key="t.code"
                            >
                                <td class="p-2">
                                    {{ t.libelle }}
                                    <span
                                        v-if="t.reference_legale"
                                        class="block text-xs text-muted-foreground"
                                        >{{ t.reference_legale }}</span
                                    >
                                </td>
                                <td class="p-2 text-right">
                                    {{ formatMontant(t.ventes) }}
                                </td>
                                <td class="p-2 text-right">
                                    {{ formatMontant(t.achats) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <section class="rounded-xl border">
                    <h2
                        class="border-b bg-muted/50 px-3 py-2 text-sm font-medium"
                    >
                        TVA récupérable
                    </h2>
                    <ul class="divide-y text-sm tabular-nums">
                        <li
                            v-for="c in declaration.deductible"
                            :key="c.compte_id"
                            class="flex gap-2 p-2"
                        >
                            <span class="font-mono">{{ c.numero }}</span>
                            <span class="min-w-0 flex-1 truncate">
                                {{ c.libelle }}
                            </span>
                            <span>{{ formatMontant(c.montant) }}</span>
                        </li>
                        <li
                            v-if="declaration.credit_anterieur"
                            class="flex justify-between p-2"
                        >
                            <span>Crédit du mois précédent</span>
                            <span>
                                {{
                                    formatMontant(declaration.credit_anterieur)
                                }}
                            </span>
                        </li>
                        <li class="flex justify-between p-2 font-medium">
                            <span>Total déductible</span>
                            <span>
                                {{
                                    formatMontant(
                                        declaration.total_deductible +
                                            declaration.credit_anterieur,
                                    )
                                }}
                            </span>
                        </li>
                    </ul>
                </section>

                <section
                    class="flex items-center justify-between rounded-xl border-2 p-4"
                    :class="
                        declaration.a_payer
                            ? 'border-primary'
                            : 'border-emerald-500'
                    "
                >
                    <div>
                        <p class="text-sm text-muted-foreground">
                            {{
                                declaration.a_payer
                                    ? 'TVA nette à payer'
                                    : 'Crédit de TVA à reporter'
                            }}
                        </p>
                        <p class="text-2xl font-semibold tabular-nums">
                            {{
                                formatMontant(
                                    declaration.a_payer ||
                                        declaration.credit_a_reporter,
                                )
                            }}
                        </p>
                    </div>
                    <span class="text-sm text-muted-foreground">
                        {{ formatDate(periode.date_debut) }} au
                        {{ formatDate(periode.date_fin) }}
                    </span>
                </section>

                <InputError :message="erreurs.liquidation" />

                <div v-if="liquidation" class="flex items-center gap-2 text-sm">
                    <FileCheck2 class="size-4 text-muted-foreground" />
                    Liquidation enregistrée :
                    <Link :href="show(liquidation.id)" class="underline">
                        {{ liquidation.numero ?? 'au brouillard' }}
                    </Link>
                </div>
                <div v-else-if="peutSaisir">
                    <Button :disabled="enCours" @click="liquider">
                        Générer l'écriture de liquidation
                    </Button>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Une OD au brouillard solde les comptes 443 et 445 vers
                        4441 (TVA due) ou 4449 (crédit à reporter), datée du
                        dernier jour du mois.
                    </p>
                </div>
            </template>

            <section class="grid gap-2">
                <div class="flex items-center justify-between">
                    <h2 class="font-medium">Codes TVA</h2>
                    <Button
                        v-if="peutParametrer"
                        size="sm"
                        variant="outline"
                        @click="edition = 'nouvelle'"
                    >
                        <Plus />Nouveau
                    </Button>
                </div>
                <ul class="divide-y rounded-xl border">
                    <li v-for="t in taxes" :key="t.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 p-3 text-left hover:bg-muted/50 disabled:hover:bg-transparent"
                            :disabled="!peutParametrer"
                            @click="edition = t"
                        >
                            <span class="w-16 font-mono text-sm">
                                {{ t.code }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate">
                                    {{ t.libelle }}
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    {{
                                        categories.find(
                                            (c) => c.value === t.categorie,
                                        )?.label
                                    }}
                                    · comptes {{ t.comptes }}
                                    <template v-if="t.date_debut || t.date_fin">
                                        · du
                                        {{
                                            t.date_debut
                                                ? formatDate(t.date_debut)
                                                : '…'
                                        }}
                                        au
                                        {{
                                            t.date_fin
                                                ? formatDate(t.date_fin)
                                                : '…'
                                        }}
                                    </template>
                                </span>
                                <span
                                    v-if="t.reference_legale"
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    {{ t.reference_legale }}
                                </span>
                            </span>
                            <Badge v-if="!t.actif" variant="secondary">
                                Inactif
                            </Badge>
                            <span class="tabular-nums">
                                {{ Number(t.taux).toLocaleString('fr-FR') }} %
                            </span>
                        </button>
                    </li>
                </ul>
                <p class="text-xs text-muted-foreground">
                    Taux normal au Niger : 19 %. Les taux réduits et les
                    exonérations dépendent de la nature de l'opération et de la
                    loi de finances en vigueur : renseignez leurs dates de
                    validité et leur référence légale, à faire valider.
                </p>
            </section>
        </template>
    </div>

    <Dialog
        :open="edition !== null"
        @update:open="(v: boolean) => !v && (edition = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {{
                        taxeEditee
                            ? `Code ${taxeEditee.code}`
                            : 'Nouveau code TVA'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Le taux d'un code déjà utilisé ne change plus : créez un
                    nouveau code.
                </DialogDescription>
            </DialogHeader>
            <Form
                :key="taxeEditee?.id ?? 'nouvelle'"
                v-bind="action"
                class="grid gap-4"
                @success="edition = null"
                v-slot="{ errors, processing }"
            >
                <div class="grid grid-cols-[7rem_1fr_5rem] gap-2">
                    <div class="grid gap-2">
                        <Label for="code">Code</Label>
                        <Input
                            id="code"
                            name="code"
                            class="uppercase"
                            maxlength="10"
                            :default-value="taxeEditee?.code"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="libelle">Libellé</Label>
                        <Input
                            id="libelle"
                            name="libelle"
                            :default-value="taxeEditee?.libelle"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="taux">Taux %</Label>
                        <Input
                            id="taux"
                            name="taux"
                            inputmode="decimal"
                            :default-value="taxeEditee?.taux"
                            required
                        />
                    </div>
                </div>
                <InputError
                    :message="errors.code || errors.libelle || errors.taux"
                />
                <div class="grid gap-2">
                    <Label for="categorie">Catégorie</Label>
                    <NativeSelect
                        id="categorie"
                        name="categorie"
                        :options="categories"
                        :default-value="taxeEditee?.categorie ?? 'normal'"
                    />
                    <InputError :message="errors.categorie" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="grid gap-2">
                        <Label for="date_debut">En vigueur du</Label>
                        <Input
                            id="date_debut"
                            name="date_debut"
                            type="date"
                            :default-value="taxeEditee?.date_debut ?? ''"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="date_fin">au</Label>
                        <Input
                            id="date_fin"
                            name="date_fin"
                            type="date"
                            :default-value="taxeEditee?.date_fin ?? ''"
                        />
                    </div>
                </div>
                <InputError :message="errors.date_debut || errors.date_fin" />
                <div class="grid gap-2">
                    <Label for="reference_legale">Référence légale</Label>
                    <Input
                        id="reference_legale"
                        name="reference_legale"
                        maxlength="150"
                        placeholder="Article du CGI, loi de finances…"
                        :default-value="taxeEditee?.reference_legale ?? ''"
                    />
                    <InputError :message="errors.reference_legale" />
                </div>
                <div class="grid gap-2">
                    <Label for="compte_collecte_id"
                        >TVA facturée (ventes)</Label
                    >
                    <NativeSelect
                        id="compte_collecte_id"
                        name="compte_collecte_id"
                        :options="comptesCollecte"
                        :default-value="
                            taxeEditee?.compte_collecte_id
                                ? String(taxeEditee.compte_collecte_id)
                                : defaut(comptesCollecte, '4431')
                        "
                    />
                    <InputError :message="errors.compte_collecte_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="compte_deductible_id">
                        TVA récupérable (achats)
                    </Label>
                    <NativeSelect
                        id="compte_deductible_id"
                        name="compte_deductible_id"
                        :options="comptesDeductible"
                        :default-value="
                            taxeEditee?.compte_deductible_id
                                ? String(taxeEditee.compte_deductible_id)
                                : defaut(comptesDeductible, '4452')
                        "
                    />
                    <InputError :message="errors.compte_deductible_id" />
                </div>
                <label
                    v-if="taxeEditee"
                    class="flex items-center gap-3 text-sm"
                >
                    <input type="hidden" name="actif" value="0" />
                    <input
                        type="checkbox"
                        name="actif"
                        value="1"
                        class="size-4"
                        :checked="taxeEditee.actif"
                    />
                    Code actif
                </label>
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        Enregistrer
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
