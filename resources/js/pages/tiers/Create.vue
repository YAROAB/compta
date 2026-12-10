<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TiersController from '@/actions/App/Http/Controllers/Comptabilite/TiersController';
import Heading from '@/components/Heading.vue';
import TiersFields from '@/components/TiersFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/tiers';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tiers', href: index() },
            { title: 'Nouveau tiers', href: '#' },
        ],
    },
});

defineProps<{
    types: Option[];
    comptes: Option[];
    comptesParDefaut: Record<string, number | null>;
    typeInitial: string;
}>();
</script>

<template>
    <Head title="Nouveau tiers" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading
            title="Nouveau tiers"
            description="Client, fournisseur, salarié ou autre tiers."
        />

        <Form
            v-bind="TiersController.store.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <TiersFields
                :errors="errors"
                :types="types"
                :comptes="comptes"
                :comptes-par-defaut="comptesParDefaut"
                :type-initial="typeInitial"
            />
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing"
            >
                Créer le tiers
            </Button>
        </Form>
    </div>
</template>
