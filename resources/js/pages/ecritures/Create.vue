<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { FileSearch } from '@lucide/vue';
import EcritureController from '@/actions/App/Http/Controllers/Comptabilite/EcritureController';
import EcritureForm from '@/components/EcritureForm.vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { index } from '@/routes/ecritures';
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
            { title: 'Nouvelle écriture', href: '#' },
        ],
    },
});

defineProps<{
    valeurs: EcritureSaisie;
    journaux: JournalSaisie[];
    comptes: CompteCompact[];
    tiers: TiersSaisie[];
    taxes: TaxeSaisie[];
    projets: ProjetSaisie[];
    plansAnalytiques: PlanAnalytiqueSaisie[];
    piece?: {
        id: number;
        nom: string;
        image: boolean;
        url: string;
        remarques: string[];
    } | null;
}>();
</script>

<template>
    <Head title="Nouvelle écriture" />

    <div class="mx-auto w-full max-w-4xl p-4">
        <Heading
            title="Nouvelle écriture"
            description="Enregistrée au brouillard : vous pourrez la corriger avant de la valider."
        />

        <Alert v-if="piece" class="mb-4">
            <FileSearch />
            <AlertTitle>Proposition à vérifier</AlertTitle>
            <AlertDescription class="space-y-2">
                <p>
                    Lue depuis
                    <a
                        :href="piece.url"
                        target="_blank"
                        class="font-medium underline underline-offset-4"
                        >{{ piece.nom }}</a
                    >. Contrôlez chaque ligne avant d'enregistrer.
                </p>
                <ul v-if="piece.remarques.length" class="list-disc pl-5">
                    <li v-for="r in piece.remarques" :key="r">{{ r }}</li>
                </ul>
                <img
                    v-if="piece.image"
                    :src="piece.url"
                    :alt="piece.nom"
                    class="max-h-64 rounded border object-contain"
                />
            </AlertDescription>
        </Alert>

        <EcritureForm
            :key="`${valeurs.journal_id}-${valeurs.date}`"
            :action="EcritureController.store()"
            :valeurs="valeurs"
            :journaux="journaux"
            :comptes="comptes"
            :tiers="tiers"
            :taxes="taxes"
            :projets="projets"
            :plans-analytiques="plansAnalytiques"
            :piece-id="piece?.id ?? null"
            :retour="index()"
            creation
        />
    </div>
</template>
