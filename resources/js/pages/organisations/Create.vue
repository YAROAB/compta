<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import OrganisationController from '@/actions/App/Http/Controllers/Comptabilite/OrganisationController';
import Heading from '@/components/Heading.vue';
import OrganisationFields from '@/components/OrganisationFields.vue';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/organisations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Organisations', href: index() },
            { title: 'Nouvelle organisation', href: create() },
        ],
    },
});

defineProps<{
    referentiels: Option[];
    systemes: Option[];
    regimesFiscaux: Option[];
}>();
</script>

<template>
    <Head title="Nouvelle organisation" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            title="Nouvelle organisation"
            description="Entreprise, association, ONG ou projet dont vous tenez la comptabilité."
        />

        <Form
            v-bind="OrganisationController.store.form()"
            class="space-y-8"
            v-slot="{ errors, processing }"
        >
            <OrganisationFields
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
                Créer l'organisation
            </Button>
        </Form>
    </div>
</template>
