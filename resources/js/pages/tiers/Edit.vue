<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TiersController from '@/actions/App/Http/Controllers/Comptabilite/TiersController';
import Heading from '@/components/Heading.vue';
import TiersFields from '@/components/TiersFields.vue';
import type { TiersFormulaire } from '@/components/TiersFields.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/tiers';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tiers', href: index() },
            { title: 'Modification', href: '#' },
        ],
    },
});

defineProps<{
    tiers: TiersFormulaire & { id: number };
    types: Option[];
    comptes: Option[];
    comptesParDefaut: Record<string, number | null>;
}>();
</script>

<template>
    <Head :title="tiers.nom" />

    <div class="mx-auto w-full max-w-2xl p-4">
        <Heading :title="tiers.nom" :description="tiers.code" />

        <Form
            v-bind="TiersController.update.form(tiers.id)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <TiersFields
                :tiers="tiers"
                :errors="errors"
                :types="types"
                :comptes="comptes"
                :comptes-par-defaut="comptesParDefaut"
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
