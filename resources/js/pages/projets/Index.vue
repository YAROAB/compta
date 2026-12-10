<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, FolderKanban, Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMontant } from '@/lib/format';
import { create, index, show } from '@/routes/projets';
import type { Projet } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Projets', href: index() }],
    },
});

defineProps<{
    projets: (Projet & {
        prevu: number;
        realise: number;
        taux: number | null;
    })[];
    peutModifier: boolean;
}>();
</script>

<template>
    <Head title="Projets" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="projets"
                title="Projets de développement"
                description="Budget par bailleur et suivi de son exécution."
            />
            <Button v-if="peutModifier" as-child size="sm" class="shrink-0">
                <Link :href="create()"><Plus />Nouveau</Link>
            </Button>
        </div>

        <div
            v-if="!projets.length"
            class="grid justify-items-center gap-2 rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <FolderKanban class="size-8" />
            <p>
                Aucun projet. Créez un projet, saisissez son budget, puis
                imputez les écritures au projet lors de la saisie.
            </p>
        </div>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="p in projets" :key="p.id">
                <Link
                    :href="show(p.id)"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <div class="grid min-w-0 flex-1 gap-1">
                        <p class="flex items-center gap-2 font-medium">
                            <span class="font-mono text-sm">{{ p.code }}</span>
                            <Badge v-if="!p.actif" variant="secondary">
                                Clos
                            </Badge>
                        </p>
                        <p class="truncate text-sm">{{ p.intitule }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ p.bailleur ?? 'Bailleur non précisé' }} ·
                            {{ formatDate(p.date_debut) }} au
                            {{ formatDate(p.date_fin) }}
                        </p>
                        <div
                            class="h-1.5 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="p.taux ?? 0"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <div
                                :class="[
                                    'h-full rounded-full',
                                    (p.taux ?? 0) > 100
                                        ? 'bg-destructive'
                                        : 'bg-primary',
                                ]"
                                :style="{
                                    width: `${Math.min(p.taux ?? 0, 100)}%`,
                                }"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            {{ formatMontant(p.realise) }} réalisés sur
                            {{ formatMontant(p.prevu) }}
                            <template v-if="p.taux !== null">
                                ({{ p.taux }} %)
                            </template>
                        </p>
                    </div>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </Link>
            </li>
        </ul>
    </div>
</template>
