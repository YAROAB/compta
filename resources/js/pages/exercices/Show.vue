<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { History, Lock, LockKeyhole, LockOpen, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ExerciceController from '@/actions/App/Http/Controllers/Comptabilite/ExerciceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatMontant, formatMois } from '@/lib/format';
import { index as ecritures, show as ecriture } from '@/routes/ecritures';
import { affecter, cloture, index, rouvrir } from '@/routes/exercices';
import type { Exercice, Periode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Exercices', href: index() },
            { title: 'Exercice', href: '#' },
        ],
    },
});

const props = defineProps<{
    exercice: Exercice;
    periodes: (Periode & { nombre_brouillard: number })[];
    peutVerrouiller: boolean;
    peutCloturer: boolean;
    resultat: number | null;
    affectation: { id: number; numero: string | null; date: string } | null;
    peutAffecter: boolean;
    comptesAffectation: { value: string; label: string }[];
    peutRouvrir: boolean;
    evenements: {
        id: number;
        action: string;
        motif: string | null;
        auteur: string | null;
        date: string | null;
        ecriture_id: number | null;
        ecriture: string | null;
    }[];
}>();

const formAffectation = useForm({
    date: '',
    decision: '',
    repartition: [
        { compte_id: '', montant: String(Math.abs(props.resultat ?? 0)) },
    ],
});

const totalReparti = computed(() =>
    formAffectation.repartition.reduce(
        (t, r) => t + (Number(r.montant.replace(',', '.')) || 0),
        0,
    ),
);

function enregistrerAffectation() {
    formAffectation.post(affecter(props.exercice.id).url, {
        preserveScroll: true,
    });
}

const reouverture = ref(false);
const formReouverture = useForm({ motif: '', confirmation: false });

function rouvrirExercice() {
    formReouverture.post(rouvrir(props.exercice.id).url, {
        preserveScroll: true,
        onSuccess: () => (reouverture.value = false),
    });
}

const erreurs = computed(
    () => formAffectation.errors as Record<string, string | undefined>,
);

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

        <section
            v-if="resultat !== null"
            class="mb-4 grid gap-3 rounded-xl border p-3"
        >
            <div class="flex items-baseline justify-between gap-2">
                <h2 class="font-medium">Résultat net</h2>
                <p
                    :class="[
                        'font-semibold tabular-nums',
                        resultat < 0 && 'text-destructive',
                    ]"
                >
                    {{ resultat >= 0 ? 'Excédent' : 'Déficit' }}
                    {{ formatMontant(Math.abs(resultat)) }}
                </p>
            </div>

            <p v-if="affectation" class="text-sm text-muted-foreground">
                Affecté le {{ formatDate(affectation.date) }} :
                <Link :href="ecriture(affectation.id)" class="underline">
                    écriture {{ affectation.numero }}
                </Link>
            </p>
            <p v-else-if="resultat === 0" class="text-sm text-muted-foreground">
                Résultat nul, rien à affecter.
            </p>
            <form
                v-else-if="peutAffecter"
                class="grid gap-3"
                @submit.prevent="enregistrerAffectation"
            >
                <p class="text-sm text-muted-foreground">
                    En attente d'affectation (compte
                    {{ resultat > 0 ? '131' : '139' }}). Saisissez la décision
                    de l'organe compétent.
                </p>
                <div class="grid grid-cols-2 gap-2">
                    <div class="grid gap-1">
                        <Label for="date-decision">Date de la décision</Label>
                        <Input
                            id="date-decision"
                            v-model="formAffectation.date"
                            type="date"
                        />
                        <InputError :message="formAffectation.errors.date" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="decision">Décision</Label>
                        <Input
                            id="decision"
                            v-model="formAffectation.decision"
                            placeholder="AG du 30/06"
                        />
                        <InputError
                            :message="formAffectation.errors.decision"
                        />
                    </div>
                </div>
                <div
                    v-for="(r, i) in formAffectation.repartition"
                    :key="i"
                    class="grid grid-cols-[minmax(0,1fr)_7rem_auto] items-start gap-2"
                >
                    <div class="grid gap-1">
                        <NativeSelect
                            v-model="r.compte_id"
                            :aria-label="`Compte ${i + 1}`"
                            placeholder="Compte de destination"
                            :options="comptesAffectation"
                        />
                        <InputError
                            :message="erreurs[`repartition.${i}.compte_id`]"
                        />
                    </div>
                    <Input
                        v-model="r.montant"
                        inputmode="decimal"
                        :aria-label="`Montant ${i + 1}`"
                        class="text-right tabular-nums"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        title="Retirer"
                        :disabled="formAffectation.repartition.length === 1"
                        @click="formAffectation.repartition.splice(i, 1)"
                    >
                        <X />
                    </Button>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="
                            formAffectation.repartition.push({
                                compte_id: '',
                                montant: '',
                            })
                        "
                    >
                        <Plus />Ligne
                    </Button>
                    <p
                        :class="[
                            'text-sm tabular-nums',
                            Math.round(totalReparti * 100) !==
                                Math.round(Math.abs(resultat) * 100) &&
                                'text-destructive',
                        ]"
                    >
                        Réparti {{ formatMontant(totalReparti) }} /
                        {{ formatMontant(Math.abs(resultat)) }}
                    </p>
                </div>
                <InputError
                    :message="
                        formAffectation.errors.repartition ??
                        erreurs.affectation
                    "
                />
                <Button
                    type="submit"
                    class="justify-self-end"
                    :disabled="formAffectation.processing"
                >
                    Enregistrer l'affectation
                </Button>
            </form>

            <div v-if="peutRouvrir" class="border-t pt-3">
                <Button
                    v-if="!reouverture"
                    variant="outline"
                    size="sm"
                    @click="reouverture = true"
                >
                    <LockOpen />Rouvrir l'exercice
                </Button>
                <form
                    v-else
                    class="grid gap-2"
                    @submit.prevent="rouvrirExercice"
                >
                    <p class="text-sm text-muted-foreground">
                        Les à-nouveaux et l'affectation seront contre-passés,
                        les mois rouverts. L'opération est tracée.
                    </p>
                    <Label for="motif">Motif</Label>
                    <textarea
                        id="motif"
                        v-model="formReouverture.motif"
                        rows="3"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                    />
                    <InputError :message="formReouverture.errors.motif" />
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="formReouverture.confirmation"
                            type="checkbox"
                            class="size-4"
                        />
                        Je confirme la réouverture
                    </label>
                    <InputError
                        :message="
                            formReouverture.errors.confirmation ??
                            (
                                formReouverture.errors as Record<
                                    string,
                                    string | undefined
                                >
                            ).reouverture
                        "
                    />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="reouverture = false"
                        >
                            Annuler
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            size="sm"
                            :disabled="formReouverture.processing"
                        >
                            Rouvrir
                        </Button>
                    </div>
                </form>
            </div>
        </section>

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

        <section v-if="evenements.length" class="mt-4 grid gap-2">
            <h2 class="flex items-center gap-2 font-medium">
                <History class="size-4" />Historique
            </h2>
            <ul class="divide-y rounded-xl border text-sm">
                <li
                    v-for="e in evenements"
                    :key="e.id"
                    class="grid gap-0.5 p-3"
                >
                    <p class="font-medium">
                        {{ e.action }}
                        <Link
                            v-if="e.ecriture_id"
                            :href="ecriture(e.ecriture_id)"
                            class="font-normal text-muted-foreground underline"
                        >
                            {{ e.ecriture }}
                        </Link>
                    </p>
                    <p class="text-muted-foreground">
                        {{ e.date ? formatDate(e.date.slice(0, 10)) : '' }}
                        {{ e.auteur ? `· ${e.auteur}` : '' }}
                    </p>
                    <p v-if="e.motif">{{ e.motif }}</p>
                </li>
            </ul>
        </section>
    </div>
</template>
