<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import OrganisationController from '@/actions/App/Http/Controllers/Comptabilite/OrganisationController';
import Heading from '@/components/Heading.vue';
import OrganisationFields from '@/components/OrganisationFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/organisations';
import type { Option, Organisation } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Organisations', href: index() },
            { title: 'Modification', href: '#' },
        ],
    },
});

defineProps<{
    organisation: Organisation;
    referentiels: Option[];
    systemes: Option[];
    regimesFiscaux: Option[];
}>();
</script>

<template>
    <Head :title="organisation.nom" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            :title="organisation.nom"
            description="Paramètres de l'organisation"
        />

        <Form
            v-bind="OrganisationController.update.form(organisation.id)"
            class="space-y-8"
            v-slot="{ errors, processing }"
        >
            <OrganisationFields
                :organisation="organisation"
                :errors="errors"
                :referentiels="referentiels"
                :systemes="systemes"
                :regimes-fiscaux="regimesFiscaux"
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
