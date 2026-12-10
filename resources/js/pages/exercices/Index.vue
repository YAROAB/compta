<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CalendarRange, ChevronRight } from '@lucide/vue';
import ExerciceController from '@/actions/App/Http/Controllers/Comptabilite/ExerciceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/exercices';
import type { Exercice } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exercices', href: index() }],
    },
});

defineProps<{
    exercices: Exercice[];
    peutGerer: boolean;
    suggestion: { libelle: string; date_debut: string; date_fin: string };
}>();
</script>

<template>
    <Head title="Exercices" />

    <div class="mx-auto grid w-full max-w-3xl gap-8 p-4">
        <section>
            <Heading
                aide="exercices"
                title="Exercices comptables"
                description="Un exercice dure 12 mois ; le premier peut aller jusqu'à 18 mois."
            />

            <p
                v-if="exercices.length === 0"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Aucun exercice pour l'instant. Créez le premier ci-dessous.
            </p>

            <ul v-else class="divide-y rounded-xl border">
                <li v-for="e in exercices" :key="e.id">
                    <Link
                        :href="show(e.id)"
                        class="flex items-center gap-3 p-4 hover:bg-muted/50"
                    >
                        <CalendarRange
                            class="size-5 shrink-0 text-muted-foreground"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ e.libelle }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ formatDate(e.date_debut) }} au
                                {{ formatDate(e.date_fin) }} ·
                                {{ e.nombre_periodes }} périodes
                            </p>
                        </div>
                        <Badge
                            :variant="
                                e.statut === 'ouvert' ? 'default' : 'secondary'
                            "
                        >
                            {{ e.statut_label }}
                        </Badge>
                        <ChevronRight class="size-4 text-muted-foreground" />
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="peutGerer" class="rounded-xl border p-4">
            <Heading
                variant="small"
                title="Nouvel exercice"
                description="Les périodes mensuelles sont créées automatiquement."
            />

            <Form
                v-bind="ExerciceController.store.form()"
                class="mt-4 grid gap-4 sm:grid-cols-3"
                reset-on-success
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="libelle">Libellé</Label>
                    <Input
                        id="libelle"
                        name="libelle"
                        :default-value="suggestion.libelle"
                        required
                    />
                    <InputError :message="errors.libelle" />
                </div>
                <div class="grid gap-2">
                    <Label for="date_debut">Début</Label>
                    <Input
                        id="date_debut"
                        name="date_debut"
                        type="date"
                        :default-value="suggestion.date_debut"
                        required
                    />
                    <InputError :message="errors.date_debut" />
                </div>
                <div class="grid gap-2">
                    <Label for="date_fin">Fin</Label>
                    <Input
                        id="date_fin"
                        name="date_fin"
                        type="date"
                        :default-value="suggestion.date_fin"
                        required
                    />
                    <InputError :message="errors.date_fin" />
                </div>
                <div class="sm:col-span-3">
                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="processing"
                    >
                        Créer l'exercice
                    </Button>
                </div>
            </Form>
        </section>
    </div>
</template>
