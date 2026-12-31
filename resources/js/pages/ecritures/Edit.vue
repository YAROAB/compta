<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import EcritureController from '@/actions/App/Http/Controllers/Comptabilite/EcritureController';
import EcritureForm from '@/components/EcritureForm.vue';
import Heading from '@/components/Heading.vue';
import { index, show } from '@/routes/ecritures';
import type {
    CompteCompact,
    EcritureSaisie,
    JournalSaisie,
    PlanAnalytiqueSaisie,
    ProjetSaisie,
    TaxeSaisie,
    TiersSaisie,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Écritures', href: index() },
            { title: 'Modification', href: '#' },
        ],
    },
});

const props = defineProps<{
    ecriture: { id: number };
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets: ProjetSaisie[];
    plansAnalytiques: PlanAnalytiqueSaisie[];
}>();

// Le fil d'Ariane repasse par la fiche que l'on modifie.
setLayoutProps({
    breadcrumbs: [
        { title: 'Écritures', href: index() },
        { title: 'Écriture', href: show(props.ecriture.id) },
        { title: 'Modification', href: '#' },
    ],
});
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
            :plans-analytiques="plansAnalytiques"
            :retour="show(ecriture.id)"
        />
    </div>
</template>
