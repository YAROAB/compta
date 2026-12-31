<script setup lang="ts">
import { Plus, Split, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { calculer, estCalcul } from '@/lib/calcul';
import { formatMontant } from '@/lib/format';
import { enCentimes, montantValide, versSaisie } from '@/lib/montant';
import { cn } from '@/lib/utils';
import type { PlanAnalytiqueSaisie, VentilationSaisie } from '@/types';

/**
 * Ventilation analytique d'une ligne d'écriture. Une liste par plan : on
 * choisit une section et elle reçoit toute la ligne. « Répartir » ouvre la
 * fenêtre de ventilation, pour partager la ligne entre plusieurs sections
 * en montant ou en pourcentage.
 */
const props = defineProps<{
    plans: PlanAnalytiqueSaisie[];
    modelValue: VentilationSaisie[];
    /** Montant de la ligne, en centimes. */
    montant: number;
    id: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [v: VentilationSaisie[]] }>();

const REPARTIR = '*';

const planDeSection = computed(() => {
    const plans = new Map<number, number>();

    for (const p of props.plans) {
        for (const s of p.sections) {
            plans.set(s.id, p.id);
        }
    }

    return plans;
});

const duPlan = (plan: PlanAnalytiqueSaisie) =>
    props.modelValue.filter(
        (v) => planDeSection.value.get(v.section_id) === plan.id,
    );

function options(plan: PlanAnalytiqueSaisie) {
    return [
        ...plan.sections.map((s) => ({
            value: String(s.id),
            label: `${s.code} · ${s.intitule}`,
        })),
        { value: REPARTIR, label: 'Répartir sur plusieurs sections…' },
    ];
}

function remplacer(plan: PlanAnalytiqueSaisie, parts: VentilationSaisie[]) {
    emit('update:modelValue', [
        ...props.modelValue.filter(
            (v) => planDeSection.value.get(v.section_id) !== plan.id,
        ),
        ...parts,
    ]);
}

// La liste revient à sa valeur quand « Répartir » est choisi puis abandonné.
const rendu = ref(0);

function choisir(plan: PlanAnalytiqueSaisie, valeur: string) {
    if (valeur === REPARTIR) {
        rendu.value++;
        ouvrir(plan);

        return;
    }

    remplacer(
        plan,
        valeur ? [{ section_id: Number(valeur), montant: '' }] : [],
    );
}

const codeSection = (plan: PlanAnalytiqueSaisie, id: number) =>
    plan.sections.find((s) => s.id === id)?.code ?? '?';

/** « SIEGE 60 % · ZINDER 40 % » */
function resume(plan: PlanAnalytiqueSaisie) {
    return duPlan(plan)
        .map((v) => {
            const part = props.montant
                ? Math.round((enCentimes(v.montant) / props.montant) * 100)
                : 0;

            return `${codeSection(plan, v.section_id)} ${part} %`;
        })
        .join(' · ');
}

/** Répartition devenue fausse : le montant de la ligne a changé depuis. */
function aRevoir(plan: PlanAnalytiqueSaisie) {
    const parts = duPlan(plan);

    return (
        parts.length > 1 &&
        parts.reduce((s, v) => s + enCentimes(v.montant), 0) !== props.montant
    );
}

/* ---------- Fenêtre de répartition ---------- */

type Part = { section: string; montant: string };

const ouvert = ref<PlanAnalytiqueSaisie | null>(null);
const parts = ref<Part[]>([]);

function ouvrir(plan: PlanAnalytiqueSaisie) {
    const existantes = duPlan(plan);

    parts.value = existantes.map((v) => ({
        section: String(v.section_id),
        montant:
            existantes.length === 1 && v.montant.trim() === ''
                ? versSaisie(props.montant)
                : v.montant,
    }));

    while (parts.value.length < 2) {
        parts.value.push({ section: '', montant: '' });
    }

    ouvert.value = plan;
}

/** « 60% » de la ligne, un calcul (« 100000/3 ») ou un montant, en centimes. */
function lire(saisie: string): number | null {
    const valeur = saisie.trim();
    const pourcent = /^(\d{1,3}(?:[.,]\d+)?)\s*%$/.exec(valeur);

    if (pourcent) {
        return Math.round(
            (props.montant * Number(pourcent[1].replace(',', '.'))) / 100,
        );
    }

    if (estCalcul(valeur)) {
        return calculer(valeur);
    }

    return montantValide(valeur) ? enCentimes(valeur) : null;
}

const total = computed(() =>
    parts.value.reduce((s, p) => s + (lire(p.montant) ?? 0), 0),
);
const reste = computed(() => props.montant - total.value);

function resoudre(part: Part) {
    const centimes = lire(part.montant);

    if (centimes !== null && part.montant.trim() !== '') {
        part.montant = versSaisie(centimes);
    }
}

/** Entrée dans une case vide accepte le reste, comme dans la grille de saisie. */
function entree(part: Part) {
    if (part.montant.trim() === '' && reste.value > 0) {
        part.montant = versSaisie(reste.value);
    } else {
        resoudre(part);
    }
}

function partsEgales() {
    const choisies = parts.value.filter((p) => p.section);

    if (choisies.length === 0) {
        return;
    }

    const part = Math.floor(props.montant / choisies.length);

    choisies.forEach((p, i) => {
        // Les centimes qui ne se partagent pas vont à la première section.
        p.montant = versSaisie(
            i === 0 ? props.montant - part * (choisies.length - 1) : part,
        );
    });
}

function sectionsLibres(plan: PlanAnalytiqueSaisie, part: Part) {
    const prises = new Set(
        parts.value.filter((p) => p !== part).map((p) => p.section),
    );

    return plan.sections
        .filter((s) => !prises.has(String(s.id)))
        .map((s) => ({
            value: String(s.id),
            label: `${s.code} · ${s.intitule}`,
        }));
}

const retenues = computed(() => parts.value.filter((p) => p.section));

const valide = computed(
    () =>
        retenues.value.length <= 1 ||
        (reste.value === 0 &&
            retenues.value.every((p) => (lire(p.montant) ?? 0) > 0) &&
            parts.value.every((p) => p.section || p.montant.trim() === '')),
);

function valider() {
    const plan = ouvert.value;

    if (!plan || !valide.value) {
        return;
    }

    remplacer(
        plan,
        retenues.value.length === 1
            ? [{ section_id: Number(retenues.value[0].section), montant: '' }]
            : retenues.value.map((p) => ({
                  section_id: Number(p.section),
                  montant: versSaisie(lire(p.montant) ?? 0),
              })),
    );
    ouvert.value = null;
}
</script>

<template>
    <template v-for="plan in plans" :key="plan.id">
        <div class="grid min-w-44 flex-1 gap-1">
            <Button
                v-if="duPlan(plan).length > 1"
                type="button"
                variant="outline"
                size="sm"
                :class="
                    cn(
                        'h-8 justify-start font-normal',
                        aRevoir(plan) && 'border-destructive text-destructive',
                    )
                "
                :title="`${plan.intitule} : modifier la répartition`"
                @click="ouvrir(plan)"
            >
                <Split />
                <span class="truncate">{{ resume(plan) }}</span>
            </Button>
            <NativeSelect
                v-else
                :id="`${id}-${plan.id}`"
                :key="rendu"
                :model-value="
                    duPlan(plan)[0] ? String(duPlan(plan)[0].section_id) : ''
                "
                :options="options(plan)"
                :placeholder="`${plan.intitule} (facultatif)`"
                :aria-label="`Section analytique, ${plan.intitule}`"
                class="h-8 text-sm"
                @update:model-value="(v) => choisir(plan, v)"
            />
            <p v-if="aRevoir(plan)" class="text-xs text-destructive">
                Le montant de la ligne a changé : revoyez la répartition.
            </p>
        </div>
    </template>

    <Dialog
        :open="ouvert !== null"
        @update:open="(v: boolean) => !v && (ouvert = null)"
    >
        <DialogContent v-if="ouvert" @keydown.enter.stop>
            <DialogHeader>
                <DialogTitle>Ventilation · {{ ouvert.intitule }}</DialogTitle>
                <DialogDescription>
                    Partagez les {{ formatMontant(montant / 100) }} de la ligne
                    entre plusieurs sections, en montant ou en pourcentage
                    (tapez « 60% »).
                </DialogDescription>
            </DialogHeader>

            <p v-if="montant === 0" class="text-sm text-destructive">
                Saisissez d'abord le montant de la ligne.
            </p>

            <div class="grid gap-2">
                <div
                    v-for="(part, i) in parts"
                    :key="i"
                    class="grid grid-cols-[minmax(0,1fr)_8rem_2rem] items-center gap-2"
                >
                    <NativeSelect
                        v-model="part.section"
                        :options="sectionsLibres(ouvert, part)"
                        placeholder="Section"
                        :aria-label="`Section ${i + 1}`"
                    />
                    <Input
                        v-model="part.montant"
                        inputmode="decimal"
                        class="text-right tabular-nums"
                        :placeholder="
                            reste > 0
                                ? formatMontant(reste / 100)
                                : 'Montant ou %'
                        "
                        :aria-label="`Montant de la section ${i + 1}`"
                        @blur="resoudre(part)"
                        @keydown.enter.prevent="entree(part)"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="text-muted-foreground"
                        :aria-label="`Retirer la section ${i + 1}`"
                        @click="parts.splice(i, 1)"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="parts.length >= ouvert.sections.length"
                    @click="parts.push({ section: '', montant: '' })"
                >
                    <Plus />Section
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="retenues.length < 2 || montant === 0"
                    @click="partsEgales"
                >
                    Parts égales
                </Button>
                <span
                    :class="
                        cn(
                            'ml-auto text-sm tabular-nums',
                            reste === 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-destructive',
                        )
                    "
                >
                    {{
                        reste === 0
                            ? 'Ligne entièrement ventilée'
                            : reste > 0
                              ? `Reste à ventiler : ${formatMontant(reste / 100)}`
                              : `Dépassement : ${formatMontant(-reste / 100)}`
                    }}
                </span>
            </div>

            <DialogFooter class="gap-2">
                <Button type="button" variant="outline" @click="ouvert = null">
                    Annuler
                </Button>
                <Button type="button" :disabled="!valide" @click="valider">
                    Valider la ventilation
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
