<script setup lang="ts">
import { Head, Link, useForm, setLayoutProps } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleX, LockKeyhole } from '@lucide/vue';
import ExerciceController from '@/actions/App/Http/Controllers/Comptabilite/ExerciceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMontant } from '@/lib/format';
import { index, show } from '@/routes/exercices';
import type { Exercice } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Exercices', href: index() },
            { title: 'Clôture', href: '#' },
        ],
    },
});

const props = defineProps<{
    exercice: Exercice;
    resultat: number;
    comptesResultat: [string, string];
    suivant: Exercice | null;
    controles: {
        libelle: string;
        ok: boolean;
        bloquant: boolean;
        detail: string | null;
    }[];
    peutCloturer: boolean;
}>();

// Le fil d'Ariane repasse par la fiche que l'on modifie.
setLayoutProps({
    breadcrumbs: [
        { title: 'Exercices', href: index() },
        { title: 'Exercice', href: show(props.exercice.id) },
        { title: 'Clôture', href: '#' },
    ],
});

const form = useForm({ confirmation: false });

function cloturer() {
    form.post(ExerciceController.cloturer(props.exercice.id).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Clôture ${exercice.libelle}`" />

    <div class="mx-auto grid w-full max-w-2xl gap-4 p-4">
        <Heading
            aide="cloture"
            :title="`Clôture de l'exercice ${exercice.libelle}`"
            :description="`Du ${formatDate(exercice.date_debut)} au ${formatDate(exercice.date_fin)} · ${exercice.statut_label}`"
        />

        <div class="grid grid-cols-2 gap-2">
            <div class="rounded-xl border p-3">
                <p class="text-sm text-muted-foreground">
                    {{
                        resultat >= 0 ? 'Résultat positif' : 'Résultat négatif'
                    }}
                </p>
                <p
                    :class="[
                        'text-lg font-semibold tabular-nums',
                        resultat < 0 && 'text-destructive',
                    ]"
                >
                    {{ formatMontant(Math.abs(resultat)) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    porté en
                    {{
                        resultat >= 0 ? comptesResultat[0] : comptesResultat[1]
                    }}, à affecter ensuite sur décision de l'organe compétent
                </p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-sm text-muted-foreground">À-nouveaux sur</p>
                <p class="text-lg font-semibold">
                    {{ suivant?.libelle ?? 'Nouvel exercice' }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{
                        suivant
                            ? `au ${formatDate(suivant.date_debut)}`
                            : 'créé automatiquement'
                    }}
                </p>
            </div>
        </div>

        <ul class="divide-y rounded-xl border">
            <li
                v-for="c in controles"
                :key="c.libelle"
                class="flex items-start gap-3 p-3"
            >
                <CircleCheck
                    v-if="c.ok"
                    class="mt-0.5 size-5 shrink-0 text-emerald-600"
                />
                <CircleX
                    v-else-if="c.bloquant"
                    class="mt-0.5 size-5 shrink-0 text-destructive"
                />
                <CircleAlert
                    v-else
                    class="mt-0.5 size-5 shrink-0 text-amber-600"
                />
                <div class="min-w-0">
                    <p class="text-sm font-medium">{{ c.libelle }}</p>
                    <p
                        v-if="c.detail"
                        class="text-sm break-words text-muted-foreground"
                    >
                        {{ c.detail }}
                    </p>
                </div>
            </li>
        </ul>

        <form
            v-if="peutCloturer"
            class="grid gap-3 rounded-xl border border-destructive/40 p-3"
            @submit.prevent="cloturer"
        >
            <p class="text-sm">
                La clôture est <strong>définitive</strong> : tous les mois sont
                verrouillés et les soldes de bilan sont reportés en à-nouveaux
                validés. Plus aucune écriture ne pourra être ajoutée à cet
                exercice.
            </p>
            <label class="flex items-start gap-2 text-sm">
                <input
                    v-model="form.confirmation"
                    type="checkbox"
                    class="mt-0.5 size-4"
                />
                Je confirme la clôture définitive de l'exercice
                {{ exercice.libelle }}.
            </label>
            <InputError :message="form.errors.confirmation" />
            <InputError
                :message="(form.errors as Record<string, string>).cloture"
            />
            <Button
                type="submit"
                variant="destructive"
                :disabled="!form.confirmation || form.processing"
            >
                <LockKeyhole />Clôturer définitivement
            </Button>
        </form>

        <Link
            :href="show(exercice.id)"
            class="text-center text-sm text-muted-foreground underline"
        >
            Retour à l'exercice
        </Link>
    </div>
</template>
