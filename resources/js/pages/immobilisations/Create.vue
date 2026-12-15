<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ImmobilisationController from '@/actions/App/Http/Controllers/Comptabilite/ImmobilisationController';
import Heading from '@/components/Heading.vue';
import ImmobilisationFields from '@/components/ImmobilisationFields.vue';
import type { CompteActif } from '@/components/ImmobilisationFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/immobilisations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Immobilisations', href: index() },
            { title: 'Nouvelle immobilisation', href: '#' },
        ],
    },
});

defineProps<{
    comptesActif: CompteActif[];
    comptesAmortissement: Option[];
    comptesDotation: Option[];
    modes: Option[];
}>();
</script>

<template>
    <Head title="Nouvelle immobilisation" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            title="Nouvelle immobilisation"
            description="Fiche du registre : l'écriture d'acquisition se saisit à part (D 2x / C 481)."
        />

        <Form
            v-bind="ImmobilisationController.store.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <ImmobilisationFields
                :errors="errors"
                :comptes-actif="comptesActif"
                :comptes-amortissement="comptesAmortissement"
                :comptes-dotation="comptesDotation"
                :modes="modes"
            />
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing"
            >
                Ajouter au registre
            </Button>
        </Form>
    </div>
</template>
