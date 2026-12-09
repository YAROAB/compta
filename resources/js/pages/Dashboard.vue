<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CalendarRange,
    FileSpreadsheet,
    NotebookPen,
    Receipt,
} from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { dashboard } from '@/routes';
import { create as saisir, index as ecritures } from '@/routes/ecritures';
import { index as exercices, show } from '@/routes/exercices';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tableau de bord', href: dashboard() }],
    },
});

defineProps<{
    exerciceEnCours: {
        id: number;
        libelle: string;
        date_debut: string;
        date_fin: string;
    } | null;
    nombreExercices: number;
    nombreBrouillard: number;
    peutSaisir: boolean;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);

const aVenir = [
    {
        icon: FileSpreadsheet,
        titre: 'TFT et notes annexes',
        texte: 'Tableau des flux de trésorerie et annexes.',
    },
    {
        icon: Receipt,
        titre: 'Projets de développement',
        texte: 'Suivi par bailleur, ressources-emplois et exécution budgétaire.',
    },
];
</script>

<template>
    <Head title="Tableau de bord" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-4">
        <Heading
            :title="organisation?.nom ?? 'Tableau de bord'"
            :description="organisation?.referentiel_label"
        />

        <section class="rounded-xl border p-4">
            <div class="flex items-start gap-3">
                <CalendarRange class="mt-0.5 size-5 text-muted-foreground" />
                <div class="flex-1">
                    <template v-if="exerciceEnCours">
                        <p class="font-medium">
                            Exercice {{ exerciceEnCours.libelle }} en cours
                        </p>
                        <p class="text-sm text-muted-foreground">
                            Du {{ formatDate(exerciceEnCours.date_debut) }} au
                            {{ formatDate(exerciceEnCours.date_fin) }}
                        </p>
                    </template>
                    <template v-else>
                        <p class="font-medium">Aucun exercice en cours</p>
                        <p class="text-sm text-muted-foreground">
                            Créez l'exercice de l'année pour commencer la
                            saisie.
                        </p>
                    </template>
                </div>
                <Button as-child size="sm" variant="outline">
                    <Link
                        :href="
                            exerciceEnCours
                                ? show(exerciceEnCours.id)
                                : exercices()
                        "
                    >
                        {{ exerciceEnCours ? 'Voir' : 'Créer' }}
                    </Link>
                </Button>
            </div>
        </section>

        <section
            v-if="exerciceEnCours"
            class="flex items-start gap-3 rounded-xl border p-4"
        >
            <NotebookPen class="mt-0.5 size-5 text-muted-foreground" />
            <div class="flex-1">
                <p class="font-medium">Écritures</p>
                <Link
                    v-if="nombreBrouillard"
                    :href="ecritures({ query: { statut: 'brouillard' } })"
                    class="text-sm text-amber-700 underline dark:text-amber-300"
                >
                    {{ nombreBrouillard }} au brouillard à valider
                </Link>
                <p v-else class="text-sm text-muted-foreground">
                    Aucun brouillard en attente.
                </p>
            </div>
            <Button v-if="peutSaisir" as-child size="sm">
                <Link :href="saisir()">Saisir</Link>
            </Button>
        </section>

        <section>
            <h2 class="mb-3 text-sm font-medium text-muted-foreground">
                Bientôt disponible
            </h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <article
                    v-for="m in aVenir"
                    :key="m.titre"
                    class="flex gap-3 rounded-xl border border-dashed p-4"
                >
                    <component
                        :is="m.icon"
                        class="size-5 shrink-0 text-muted-foreground"
                    />
                    <div>
                        <p class="font-medium">{{ m.titre }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ m.texte }}
                        </p>
                    </div>
                </article>
            </div>
        </section>
    </div>
</template>
