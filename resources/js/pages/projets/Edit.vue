<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ProjetController from '@/actions/App/Http/Controllers/Comptabilite/ProjetController';
import Heading from '@/components/Heading.vue';
import ProjetFields from '@/components/ProjetFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/projets';
import type { Projet } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Projets', href: index() }],
    },
});

defineProps<{
    projet: Projet;
    comptesTresorerie: { value: string; label: string }[];
}>();
</script>

<template>
    <Head :title="`Modifier ${projet.code}`" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading :title="`Modifier ${projet.code}`" />

        <Form
            v-bind="ProjetController.update.form(projet.id)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <ProjetFields
                :projet="projet"
                :errors="errors"
                :comptes-tresorerie="comptesTresorerie"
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
