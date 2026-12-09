<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Lock, LockOpen } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { formatDate, formatMois } from '@/lib/format';
import { index } from '@/routes/exercices';
import type { Exercice, Periode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exercices', href: index() }],
    },
});

defineProps<{
    exercice: Exercice;
    periodes: Periode[];
}>();
</script>

<template>
    <Head :title="`Exercice ${exercice.libelle}`" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <Heading
            :title="`Exercice ${exercice.libelle}`"
            :description="`Du ${formatDate(exercice.date_debut)} au ${formatDate(exercice.date_fin)} · ${exercice.statut_label}`"
        />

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
                </div>
                <Badge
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
