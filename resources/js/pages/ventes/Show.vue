<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { FileDown, FileText, Pencil, Send, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import VenteController from '@/actions/App/Http/Controllers/Comptabilite/VenteController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { formatDate, formatMontant } from '@/lib/format';
import { show as showEcriture } from '@/routes/ecritures';
import { edit, index, pdf, show } from '@/routes/ventes';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Factures et devis', href: index() },
            { title: 'Document', href: '#' },
        ],
    },
});

type Ligne = {
    id: number;
    designation: string;
    quantite: string;
    prix_unitaire: string;
    taxe: string | null;
    compte: string;
    montant_ht: string;
};

type Lien = { id: number; numero: string | null };

const props = defineProps<{
    document: {
        id: number;
        type: 'devis' | 'facture';
        type_label: string;
        numero: string | null;
        statut: 'brouillon' | 'emis' | 'transforme';
        statut_label: string;
        date: string;
        date_echeance: string | null;
        objet: string | null;
        notes: string | null;
        client: {
            id: number;
            nom: string;
            nif: string | null;
            adresse: string | null;
        };
        lignes: Ligne[];
        tva: { code: string; libelle: string; base: string; montant: string }[];
        total_ht: string;
        total_tva: string;
        total_ttc: string;
        en_lettres: string;
        devis: Lien | null;
        facture: Lien | null;
        ecriture: {
            id: number;
            numero: string | null;
            validee: boolean;
        } | null;
    };
    peutSaisir: boolean;
}>();

const page = usePage();
const erreurs = computed(() => page.props.errors as Record<string, string>);

const facture = computed(() => props.document.type === 'facture');
const brouillon = computed(() => props.document.statut === 'brouillon');
const titre = computed(
    () =>
        `${props.document.type_label} ${props.document.numero ?? 'brouillon'}`,
);

const enCours = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (enCours.value = true),
    onFinish: () => (enCours.value = false),
};

const emission = ref(false);

function emettre() {
    router.post(
        VenteController.emettre(props.document.id).url,
        {},
        {
            ...options,
            onSuccess: () => (emission.value = false),
        },
    );
}

function transformer() {
    router.post(
        VenteController.transformer(props.document.id).url,
        {},
        options,
    );
}

const suppression = ref(false);

function supprimer() {
    router.delete(VenteController.destroy(props.document.id).url, options);
}
</script>

<template>
    <Head :title="titre" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                :title="titre"
                :description="`${document.client.nom} · ${formatDate(document.date)}${document.objet ? ` · ${document.objet}` : ''}`"
            />
            <Badge variant="outline">{{ document.statut_label }}</Badge>
        </div>

        <p
            v-if="document.devis"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Issue du devis
            <Link :href="show(document.devis.id)" class="font-medium underline">
                {{ document.devis.numero }} </Link
            >.
        </p>
        <p
            v-if="document.facture"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Facturé :
            <Link
                :href="show(document.facture.id)"
                class="font-medium underline"
            >
                {{ document.facture.numero ?? 'facture brouillon' }} </Link
            >.
        </p>
        <p
            v-if="document.ecriture"
            class="rounded-xl border bg-muted/50 p-3 text-sm"
        >
            Écriture de vente :
            <Link
                :href="showEcriture(document.ecriture.id)"
                class="font-medium underline"
            >
                {{ document.ecriture.numero ?? 'au brouillard' }}
            </Link>
            <span v-if="!document.ecriture.validee" class="block">
                Elle reste à valider dans les écritures.
            </span>
        </p>
        <p
            v-else-if="facture && document.statut === 'emis'"
            class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
        >
            L'écriture de cette facture a été supprimée.
            <button
                v-if="peutSaisir"
                type="button"
                class="font-medium underline"
                :disabled="enCours"
                @click="emettre"
            >
                La générer de nouveau
            </button>
        </p>

        <InputError :message="erreurs.facture ?? erreurs.date" />

        <div class="flex flex-wrap gap-2">
            <Button as-child variant="outline" size="sm">
                <a :href="pdf(document.id).url" target="_blank">
                    <FileText />Voir le PDF
                </a>
            </Button>
            <Button as-child variant="outline" size="sm">
                <a :href="pdf(document.id, { query: { telecharger: 1 } }).url">
                    <FileDown />Télécharger
                </a>
            </Button>
            <template v-if="peutSaisir && brouillon">
                <Button as-child variant="outline" size="sm">
                    <Link :href="edit(document.id)"><Pencil />Modifier</Link>
                </Button>
                <Button variant="outline" size="sm" @click="suppression = true">
                    <Trash2 />Supprimer
                </Button>
                <Button
                    v-if="facture"
                    size="sm"
                    :disabled="enCours"
                    @click="emission = true"
                >
                    <Send />Émettre
                </Button>
                <Button
                    v-else
                    size="sm"
                    :disabled="enCours"
                    @click="transformer"
                >
                    <FileText />Transformer en facture
                </Button>
            </template>
        </div>

        <section class="grid gap-1 rounded-xl border p-3 text-sm">
            <p class="text-xs text-muted-foreground uppercase">Client</p>
            <p class="font-medium">{{ document.client.nom }}</p>
            <p v-if="document.client.adresse" class="text-muted-foreground">
                {{ document.client.adresse }}
            </p>
            <p v-if="document.client.nif" class="text-muted-foreground">
                NIF {{ document.client.nif }}
            </p>
            <p v-if="document.date_echeance" class="text-muted-foreground">
                {{ facture ? 'Échéance' : "Valable jusqu'au" }}
                {{ formatDate(document.date_echeance) }}
            </p>
        </section>

        <ul class="divide-y rounded-xl border">
            <li v-for="l in document.lignes" :key="l.id" class="grid gap-1 p-3">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="min-w-0 flex-1 font-medium">
                        {{ l.designation }}
                    </span>
                    <span class="font-medium tabular-nums">
                        {{ formatMontant(l.montant_ht) }}
                    </span>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ l.quantite }} × {{ formatMontant(l.prix_unitaire) }}
                    {{ l.taxe ? ` · ${l.taxe}` : '' }} · {{ l.compte }}
                </p>
            </li>
        </ul>

        <dl
            class="ml-auto grid w-full max-w-xs grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm"
        >
            <dt class="text-muted-foreground">Total HT</dt>
            <dd class="text-right tabular-nums">
                {{ formatMontant(document.total_ht) }}
            </dd>
            <template v-for="t in document.tva" :key="t.code">
                <dt class="text-muted-foreground">{{ t.libelle }}</dt>
                <dd class="text-right tabular-nums">
                    {{ formatMontant(t.montant) }}
                </dd>
            </template>
            <dt class="border-t pt-1 font-semibold">Total TTC</dt>
            <dd class="border-t pt-1 text-right font-semibold tabular-nums">
                {{ formatMontant(document.total_ttc) }}
            </dd>
        </dl>
        <p class="text-sm text-muted-foreground italic">
            {{ document.en_lettres }}
        </p>

        <p
            v-if="document.notes"
            class="rounded-xl border p-3 text-sm whitespace-pre-line"
        >
            {{ document.notes }}
        </p>
    </div>

    <Dialog v-model:open="emission">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Émettre la facture ?</DialogTitle>
                <DialogDescription>
                    Elle reçoit son numéro définitif et ne se modifie plus.
                    L'écriture de vente est créée au brouillard du journal des
                    ventes.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="emission = false">
                    Annuler
                </Button>
                <Button :disabled="enCours" @click="emettre">Émettre</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="suppression">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Supprimer ce document ?</DialogTitle>
                <DialogDescription>
                    {{ titre }} sera définitivement supprimé.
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
</template>
