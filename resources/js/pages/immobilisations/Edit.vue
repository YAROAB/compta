<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ImmobilisationController from '@/actions/App/Http/Controllers/Comptabilite/ImmobilisationController';
import Heading from '@/components/Heading.vue';
import ImmobilisationFields from '@/components/ImmobilisationFields.vue';
import type {
    CompteActif,
    ImmobilisationFormulaire,
} from '@/components/ImmobilisationFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/immobilisations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Immobilisations', href: index() }],
    },
});

defineProps<{
    immobilisation: ImmobilisationFormulaire;
    verrouille: boolean;
    comptesActif: CompteActif[];
    comptesAmortissement: Option[];
    comptesDotation: Option[];
    modes: Option[];
}>();
</script>

<template>
    <Head :title="`Modifier ${immobilisation.code}`" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            :title="immobilisation.libelle"
            :description="immobilisation.code"
        />

        <Form
            v-bind="ImmobilisationController.update.form(immobilisation.id)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <ImmobilisationFields
                :immobilisation="immobilisation"
                :verrouille="verrouille"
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
                Enregistrer
            </Button>
        </Form>
    </div>
</template>
