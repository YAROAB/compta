<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ModeleEcritureController from '@/actions/App/Http/Controllers/Comptabilite/ModeleEcritureController';
import EcritureForm from '@/components/EcritureForm.vue';
import Heading from '@/components/Heading.vue';
import { index as ecritures } from '@/routes/ecritures';
import { index } from '@/routes/modeles-ecriture';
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
        breadcrumbs: [
            { title: 'Écritures', href: ecritures() },
            { title: 'Modèles et abonnements', href: index() },
            { title: 'Modèle', href: '#' },
        ],
    },
});

defineProps<{
    modele: { id: number; nom: string };
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets: ProjetSaisie[];
}>();
</script>

<template>
    <Head :title="`Modèle ${modele.nom}`" />

    <div class="mx-auto w-full max-w-4xl p-4">
        <Heading
            :title="`Modèle « ${modele.nom} »`"
            description="Lignes recopiées à chaque utilisation ou échéance. La date sert seulement au contrôle de la TVA ; le calendrier se règle depuis la liste des modèles."
        />

        <EcritureForm
            :action="ModeleEcritureController.update(modele.id)"
            :valeurs="valeurs"
            :journaux="journaux"
            :comptes="comptes"
            :tiers="tiers"
            :taxes="taxes"
            :projets="projets"
            :retour="index()"
        />
    </div>
</template>
