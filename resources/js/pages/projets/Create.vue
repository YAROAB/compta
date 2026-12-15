<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ProjetController from '@/actions/App/Http/Controllers/Comptabilite/ProjetController';
import Heading from '@/components/Heading.vue';
import ProjetFields from '@/components/ProjetFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/projets';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projets', href: index() },
            { title: 'Nouveau projet', href: '#' },
        ],
    },
});

defineProps<{ comptesTresorerie: { value: string; label: string }[] }>();
</script>

<template>
    <Head title="Nouveau projet" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            title="Nouveau projet"
            description="Projet de développement financé par un bailleur."
        />

        <Form
            v-bind="ProjetController.store.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <ProjetFields
                :errors="errors"
                :comptes-tresorerie="comptesTresorerie"
            />
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing"
            >
                Créer le projet
            </Button>
        </Form>
    </div>
</template>
