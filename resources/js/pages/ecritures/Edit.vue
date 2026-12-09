<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import EcritureController from '@/actions/App/Http/Controllers/Comptabilite/EcritureController';
import EcritureForm from '@/components/EcritureForm.vue';
import Heading from '@/components/Heading.vue';
import { index } from '@/routes/ecritures';
import type {
    CompteCompact,
    EcritureSaisie,
    JournalSaisie,
    ProjetSaisie,
    TaxeSaisie,
    TiersSaisie,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Écritures', href: index() }],
    },
});

defineProps<{
    ecriture: { id: number };
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets: ProjetSaisie[];
}>();
</script>

<template>
    <Head title="Modifier l'écriture" />

    <div class="mx-auto w-full max-w-4xl p-4">
        <Heading
            title="Modifier l'écriture"
            description="Écriture au brouillard."
        />

        <EcritureForm
            :action="EcritureController.update(ecriture.id)"
            :valeurs="valeurs"
            :journaux="journaux"
            :comptes="comptes"
            :tiers="tiers"
            :taxes="taxes"
            :projets="projets"
        />
    </div>
</template>
