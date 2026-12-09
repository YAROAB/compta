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
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets: ProjetSaisie[];
}>();
</script>

<template>
    <Head title="Nouvelle écriture" />

    <div class="mx-auto w-full max-w-4xl p-4">
        <Heading
            title="Nouvelle écriture"
            description="Enregistrée au brouillard : vous pourrez la corriger avant de la valider."
        />

        <EcritureForm
            :key="`${valeurs.journal_id}-${valeurs.date}`"
            :action="EcritureController.store()"
            :valeurs="valeurs"
            :journaux="journaux"
            :comptes="comptes"
            :tiers="tiers"
            :taxes="taxes"
            :projets="projets"
            creation
        />
    </div>
</template>
