<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { useInfobulles } from '@/composables/useInfobulles';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Apparence',
                href: edit(),
            },
        ],
    },
});

const { actives, activer } = useInfobulles();
</script>

<template>
    <Head title="Apparence" />

    <h1 class="sr-only">Apparence</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Apparence"
            description="Personnalisez l'apparence de l'application"
        />
        <AppearanceTabs />
    </div>

    <div class="mt-10 space-y-4">
        <Heading
            variant="small"
            title="Infobulles d'aide"
            description="Le symbole d'information à côté du titre de chaque module explique son principe et l'origine de ses données."
        />
        <label class="flex items-center gap-2 text-sm">
            <Checkbox
                :model-value="actives"
                @update:model-value="(v) => activer(v === true)"
            />
            Afficher les infobulles d'aide
        </label>
        <p class="text-sm text-muted-foreground">
            Ce réglage est mémorisé sur cet appareil.
        </p>
    </div>
</template>
