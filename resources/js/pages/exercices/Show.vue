<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Lock, LockKeyhole, LockOpen } from '@lucide/vue';
import { computed } from 'vue';
import ExerciceController from '@/actions/App/Http/Controllers/Comptabilite/ExerciceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMois } from '@/lib/format';
import { index as ecritures } from '@/routes/ecritures';
import { cloture, index } from '@/routes/exercices';
import type { Exercice, Periode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exercices', href: index() }],
    },
});

defineProps<{
    exercice: Exercice;
    periodes: (Periode & { nombre_brouillard: number })[];
    peutVerrouiller: boolean;
    peutCloturer: boolean;
}>();

const page = usePage();
const erreur = computed(
    () => (page.props.errors as Record<string, string>).periode,
);

function basculer(periode: Periode) {
    router.post(
        ExerciceController.basculerPeriode(periode.id).url,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`Exercice ${exercice.libelle}`" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <Heading
            :title="`Exercice ${exercice.libelle}`"
            :description="`Du ${formatDate(exercice.date_debut)} au ${formatDate(exercice.date_fin)} · ${exercice.statut_label}`"
        />

        <Button
            v-if="peutCloturer"
            variant="outline"
            class="mb-3 w-full sm:w-auto"
            as-child
        >
            <Link :href="cloture(exercice.id)">
                <LockKeyhole />Clôturer l'exercice
            </Link>
        </Button>

        <InputError :message="erreur" class="mb-3" />

        <ul class="divide-y rounded-xl border">
            <li
                v-for="p in periodes"
                :key="p.id"
                class="flex items-center gap-3 p-3"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-medium"
                >
                    {{ p.numero }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium capitalize">
                        {{ formatMois(p.date_debut) }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ formatDate(p.date_debut) }} au
                        {{ formatDate(p.date_fin) }}
                    </p>
                    <Link
                        v-if="p.nombre_brouillard"
                        :href="
                            ecritures({
                                query: {
                                    exercice: exercice.id,
                                    statut: 'brouillard',
                                },
                            })
                        "
                        class="text-sm text-amber-700 underline dark:text-amber-300"
                    >
                        {{ p.nombre_brouillard }} au brouillard
                    </Link>
                </div>
                <Button
                    v-if="peutVerrouiller"
                    variant="outline"
                    size="sm"
                    :title="
                        p.statut === 'ouverte'
                            ? 'Verrouiller le mois'
                            : 'Rouvrir le mois'
                    "
                    @click="basculer(p)"
                >
                    <LockOpen v-if="p.statut === 'ouverte'" />
                    <Lock v-else />
                    {{ p.statut_label }}
                </Button>
                <Badge
                    v-else
                    :variant="p.statut === 'ouverte' ? 'outline' : 'secondary'"
                >
                    <LockOpen v-if="p.statut === 'ouverte'" class="size-3" />
                    <Lock v-else class="size-3" />
                    {{ p.statut_label }}
                </Badge>
            </li>
        </ul>
    </div>
</template>
