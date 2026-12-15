<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import VenteController from '@/actions/App/Http/Controllers/Comptabilite/VenteController';
import DocumentVenteForm from '@/components/DocumentVenteForm.vue';
import Heading from '@/components/Heading.vue';
import { index } from '@/routes/ventes';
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
            { title: 'Nouveau document', href: '#' },
        ],
    },
});

const props = defineProps<{
    type: 'devis' | 'facture';
    valeurs: DocumentVenteSaisie;
    clients: Option[];
    comptes: CompteCompact[];
    taxes: TaxeVente[];
}>();

const titre = computed(() =>
    props.type === 'devis' ? 'Nouveau devis' : 'Nouvelle facture',
);
</script>

<template>
    <Head :title="titre" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <Heading
            :title="titre"
            :description="
                type === 'devis'
                    ? 'Numéroté dès son enregistrement, transformable en facture.'
                    : 'Enregistrée en brouillon : elle reçoit son numéro et son écriture à l\'émission.'
            "
        />

        <DocumentVenteForm
            :action="VenteController.store()"
            :type="type"
            :valeurs="valeurs"
            :clients="clients"
            :comptes="comptes"
            :taxes="taxes"
        />
    </div>
</template>
