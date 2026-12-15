<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import VenteController from '@/actions/App/Http/Controllers/Comptabilite/VenteController';
import DocumentVenteForm from '@/components/DocumentVenteForm.vue';
import Heading from '@/components/Heading.vue';
import { index, show } from '@/routes/ventes';
import type {
    CompteCompact,
    DocumentVenteSaisie,
    Option,
    TaxeVente,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Factures et devis', href: index() },
            { title: 'Modification', href: '#' },
        ],
    },
});

const props = defineProps<{
    document: { id: number; type: string; numero: string | null };
    type: 'devis' | 'facture';
    valeurs: DocumentVenteSaisie;
    clients: Option[];
    comptes: CompteCompact[];
    taxes: TaxeVente[];
}>();

// Le fil d'Ariane repasse par la fiche que l'on modifie.
setLayoutProps({
    breadcrumbs: [
        { title: 'Factures et devis', href: index() },
        { title: 'Document', href: show(props.document.id) },
        { title: 'Modification', href: '#' },
    ],
});

const titre = computed(() =>
    props.type === 'devis'
        ? `Modifier le devis ${props.document.numero ?? ''}`
        : 'Modifier la facture brouillon',
);
</script>

<template>
    <Head :title="titre" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <Heading :title="titre" />

        <DocumentVenteForm
            :action="VenteController.update(document.id)"
            :type="type"
            :valeurs="valeurs"
            :clients="clients"
            :comptes="comptes"
            :taxes="taxes"
        />
    </div>
</template>
