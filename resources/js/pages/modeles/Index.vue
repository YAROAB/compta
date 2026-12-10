<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarClock, Pencil, Play, Repeat, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ModeleEcritureController from '@/actions/App/Http/Controllers/Comptabilite/ModeleEcritureController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PlanningModeleFields from '@/components/PlanningModeleFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDate, formatMontant } from '@/lib/format';
import { index as ecritures } from '@/routes/ecritures';
import { edit, index, utiliser } from '@/routes/modeles-ecriture';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Écritures', href: ecritures() },
            { title: 'Modèles et abonnements', href: index() },
        ],
    },
});

type Modele = {
    id: number;
    nom: string;
    libelle: string;
    reference: string | null;
    journal: string;
    montant: string;
    periodicite: string | null;
    periodicite_label: string | null;
    prochaine_echeance: string | null;
    date_fin: string | null;
    actif: boolean;
    du: boolean;
    termine: boolean;
};

const props = defineProps<{
    modeles: Modele[];
    periodicites: Option[];
    peutSaisir: boolean;
}>();

const page = usePage();
const erreurGeneration = computed(
    () => (page.props.errors as Record<string, string>).generation,
);
const nombreDus = computed(() => props.modeles.filter((m) => m.du).length);

const enCours = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (enCours.value = true),
    onFinish: () => (enCours.value = false),
};

function generer(modele?: Modele) {
    router.post(
        ModeleEcritureController.generer().url,
        modele ? { modele: modele.id } : {},
        options,
    );
}

const planning = ref<Modele | null>(null);
const suppression = ref<Modele | null>(null);

function supprimer() {
    if (suppression.value) {
        router.delete(
            ModeleEcritureController.destroy(suppression.value.id).url,
            {
                ...options,
                onSuccess: () => (suppression.value = null),
            },
        );
    }
}

function etat(m: Modele): string {
    if (!m.periodicite) {
        return 'Modèle seul';
    }

    if (m.termine) {
        return `${m.periodicite_label} · terminé`;
    }

    return `${m.periodicite_label} · prochaine le ${formatDate(m.prochaine_echeance ?? '')}`;
}
</script>

<template>
    <Head title="Modèles et abonnements" />

    <div class="mx-auto grid w-full max-w-3xl grid-cols-1 gap-4 p-4">
        <Heading
            aide="modeles"
            title="Modèles et abonnements"
            description="Écritures types (loyer, salaires, électricité) à réutiliser ou à générer chaque période au brouillard."
        />

        <div
            v-if="peutSaisir && nombreDus > 0"
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
        >
            <span
                >{{ nombreDus }} abonnement(s) ont une échéance à générer.</span
            >
            <Button size="sm" :disabled="enCours" @click="generer()">
                <Play />Tout générer
            </Button>
        </div>

        <InputError
            v-if="erreurGeneration"
            class="whitespace-pre-line"
            :message="erreurGeneration"
        />

        <p
            v-if="modeles.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucun modèle. Ouvrez une écriture puis « Enregistrer comme modèle »
            pour créer un abonnement.
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li
                v-for="m in modeles"
                :key="m.id"
                class="grid grid-cols-1 gap-2 p-3"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="flex h-9 w-12 shrink-0 items-center justify-center rounded-md bg-muted font-mono text-sm font-semibold"
                    >
                        {{ m.journal }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ m.nom }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ etat(m) }}
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="text-sm tabular-nums">
                            {{ formatMontant(m.montant) }}
                        </span>
                        <Badge
                            v-if="m.du"
                            variant="outline"
                            class="border-amber-400 text-amber-700 dark:text-amber-300"
                        >
                            à générer
                        </Badge>
                        <Badge v-else-if="!m.actif" variant="secondary">
                            suspendu
                        </Badge>
                    </div>
                </div>

                <div v-if="peutSaisir" class="flex flex-wrap gap-1">
                    <Button
                        v-if="m.du"
                        size="sm"
                        :disabled="enCours"
                        @click="generer(m)"
                    >
                        <Play />Générer
                    </Button>
                    <Button as-child size="sm" variant="outline">
                        <Link :href="utiliser(m.id)"><Repeat />Utiliser</Link>
                    </Button>
                    <Button size="sm" variant="ghost" @click="planning = m">
                        <CalendarClock />Calendrier
                    </Button>
                    <Button as-child size="sm" variant="ghost">
                        <Link :href="edit(m.id)"><Pencil />Lignes</Link>
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive"
                        aria-label="Supprimer"
                        @click="suppression = m"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </li>
        </ul>
    </div>

    <Dialog
        :open="planning !== null"
        @update:open="(o) => !o && (planning = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Calendrier de « {{ planning?.nom }} »</DialogTitle>
                <DialogDescription>
                    Les échéances passées non générées seront rattrapées à la
                    prochaine génération.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-if="planning"
                :key="planning.id"
                v-bind="ModeleEcritureController.planifier.form(planning.id)"
                class="grid gap-4"
                @success="planning = null"
                v-slot="{ errors, processing }"
            >
                <PlanningModeleFields
                    :periodicites="periodicites"
                    :errors="errors"
                    :valeurs="planning"
                    avec-actif
                />
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        Enregistrer
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="suppression !== null"
        @update:open="(o) => !o && (suppression = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle
                    >Supprimer « {{ suppression?.nom }} » ?</DialogTitle
                >
                <DialogDescription>
                    Les écritures déjà générées sont conservées.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="suppression = null">
                    Annuler
                </Button>
                <Button
                    variant="destructive"
                    :disabled="enCours"
                    @click="supprimer"
                >
                    Supprimer
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
