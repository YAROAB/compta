<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import NoteRedigee from '@/components/NoteRedigee.vue';
import { Button } from '@/components/ui/button';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, notes as notesRoute } from '@/routes/etats';
import type { ExerciceOption, FiltresPeriode } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'États financiers', href: index() },
            { title: 'Notes annexes', href: notesRoute() },
        ],
    },
});

type Mouvement = {
    libelle: string;
    ouverture: number;
    augmentation: number;
    diminution: number;
    cloture: number;
};

type Note =
    | {
          code: string;
          titre: string;
          type: 'texte';
          aide: string | null;
          contenu: string;
      }
    | {
          code: string;
          titre: string;
          type: 'mouvements';
          aide: string | null;
          colonnes: [string, string];
          lignes: Mouvement[];
          total: Mouvement;
      }
    | {
          code: string;
          titre: string;
          type: 'comparatif';
          aide: string | null;
          avec_n1: boolean;
          groupes: {
              titre: string | null;
              lignes: {
                  numero: string | null;
                  libelle: string;
                  n: number;
                  n1: number;
                  deduire: boolean;
              }[];
              total: { n: number; n1: number } | null;
          }[];
      };

const props = defineProps<{
    referentiel: 'syscohada' | 'sycebnl';
    exercices: ExerciceOption[];
    filtres: FiltresPeriode | null;
    exercice: number | null;
    exercicePrecedent: string | null;
    peutRediger: boolean;
    notes: Note[] | null;
}>();

const page = usePage();
const organisation = computed(() => page.props.organisation);
const norme = computed(() =>
    props.referentiel === 'sycebnl' ? 'SYCEBNL' : 'SYSCOHADA révisé',
);

const exerciceLibelle = computed(
    () =>
        props.exercices.find((e) => e.value === String(props.filtres?.exercice))
            ?.label ?? '',
);

const vide = (n: Note) =>
    n.type === 'mouvements'
        ? n.lignes.length === 0
        : n.type === 'comparatif'
          ? n.groupes.every((g) => g.lignes.length === 0)
          : false;

const { appliquer } = useFiltres(notesRoute().url);

function changer(champ: 'exercice' | 'brouillard', valeur: string | boolean) {
    if (!props.filtres) {
        return;
    }

    appliquer({
        exercice:
            champ === 'exercice' ? String(valeur) : props.filtres.exercice,
        brouillard: (champ === 'brouillard' ? valeur : props.filtres.brouillard)
            ? 1
            : null,
    });
}

function imprimer() {
    window.print();
}

const m = (v: number) => (v === 0 ? '-' : formatMontant(v));

const variation = (n: number, n1: number) =>
    n1 === 0 ? '' : `${Math.round(((n - n1) / Math.abs(n1)) * 100)} %`;
</script>

<template>
    <Head title="Notes annexes" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <Heading
            aide="notes"
            :title="`Notes annexes · ${norme}`"
            :description="
                filtres
                    ? `${organisation?.nom} · exercice ${exerciceLibelle} clos le ${formatDate(filtres.au)}${filtres.brouillard ? ' · provisoire' : ''}`
                    : 'Aucun exercice'
            "
        />

        <template v-if="filtres && notes && exercice">
            <div class="grid gap-2 print:hidden">
                <NativeSelect
                    aria-label="Exercice"
                    :model-value="String(filtres.exercice)"
                    :options="exercices"
                    @update:model-value="(v) => changer('exercice', v)"
                />
                <div class="flex items-center justify-between gap-2">
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="filtres.brouillard"
                            @change="
                                (e: Event) =>
                                    changer(
                                        'brouillard',
                                        (e.target as HTMLInputElement).checked,
                                    )
                            "
                        />
                        Inclure le brouillard
                    </label>
                    <Button variant="outline" size="sm" @click="imprimer">
                        <Printer />Imprimer
                    </Button>
                </div>
                <nav class="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-1">
                    <a
                        v-for="n in notes"
                        :key="n.code"
                        :href="`#note-${n.code}`"
                        :class="
                            cn(
                                'shrink-0 rounded-full border px-2.5 py-0.5 text-xs tabular-nums hover:bg-muted',
                                vide(n) && 'text-muted-foreground',
                            )
                        "
                    >
                        {{ n.code }}
                    </a>
                </nav>
            </div>

            <section
                v-for="n in notes"
                :id="`note-${n.code}`"
                :key="n.code"
                class="grid scroll-mt-4 break-inside-avoid gap-2 rounded-xl border p-3"
            >
                <h2 class="font-medium">
                    <span class="text-muted-foreground">Note {{ n.code }}</span>
                    · {{ n.titre }}
                </h2>

                <NoteRedigee
                    v-if="n.type === 'texte'"
                    :key="`${exercice}-${n.code}-${n.contenu}`"
                    :exercice="exercice"
                    :code="n.code"
                    :aide="n.aide"
                    :contenu="n.contenu"
                    :peut-rediger="peutRediger"
                />

                <p v-else-if="vide(n)" class="text-sm text-muted-foreground">
                    Néant.
                </p>

                <div v-else-if="n.type === 'mouvements'" class="grid text-sm">
                    <div
                        v-for="(l, i) in [...n.lignes, n.total]"
                        :key="i"
                        :class="
                            cn(
                                'grid gap-1 border-b border-border/50 py-2 last:border-0',
                                i === n.lignes.length && 'font-semibold',
                            )
                        "
                    >
                        <p>{{ l.libelle }}</p>
                        <dl
                            class="grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs tabular-nums sm:grid-cols-4"
                        >
                            <div class="flex justify-between gap-2">
                                <dt class="text-muted-foreground">Ouverture</dt>
                                <dd>{{ m(l.ouverture) }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-muted-foreground">
                                    {{ n.colonnes[0] }}
                                </dt>
                                <dd>{{ m(l.augmentation) }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-muted-foreground">
                                    {{ n.colonnes[1] }}
                                </dt>
                                <dd>{{ m(l.diminution) }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-muted-foreground">Clôture</dt>
                                <dd class="font-medium">{{ m(l.cloture) }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <div v-else class="grid gap-3 text-sm">
                    <div
                        class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 text-xs text-muted-foreground"
                    >
                        <span></span>
                        <span class="w-24 text-right">Exercice</span>
                        <span class="w-24 text-right">{{
                            n.avec_n1 ? exercicePrecedent : 'N-1'
                        }}</span>
                    </div>
                    <div v-for="(g, gi) in n.groupes" :key="gi" class="grid">
                        <p
                            v-if="g.titre"
                            class="text-xs font-medium text-muted-foreground uppercase"
                        >
                            {{ g.titre }}
                        </p>
                        <div
                            v-for="l in g.lignes"
                            :key="l.libelle"
                            class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 border-b border-border/50 py-1.5 tabular-nums"
                        >
                            <span class="min-w-0">
                                <span
                                    v-if="l.numero"
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ l.numero }}</span
                                >
                                {{ l.deduire ? 'Moins : ' : '' }}{{ l.libelle }}
                            </span>
                            <span class="w-24 text-right">{{ m(l.n) }}</span>
                            <span
                                class="w-24 text-right text-muted-foreground"
                                >{{ n.avec_n1 ? m(l.n1) : '' }}</span
                            >
                        </div>
                        <div
                            v-if="g.total"
                            class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-3 pt-1.5 font-semibold tabular-nums"
                        >
                            <span>
                                Total
                                <span
                                    v-if="n.avec_n1"
                                    class="text-xs font-normal text-muted-foreground"
                                    >{{
                                        variation(g.total.n, g.total.n1)
                                    }}</span
                                >
                            </span>
                            <span class="w-24 text-right">{{
                                m(g.total.n)
                            }}</span>
                            <span class="w-24 text-right">{{
                                n.avec_n1 ? m(g.total.n1) : ''
                            }}</span>
                        </div>
                    </div>
                </div>

                <p
                    v-if="n.type !== 'texte' && n.aide"
                    class="text-xs text-muted-foreground"
                >
                    {{ n.aide }}
                </p>
            </section>

            <p class="text-xs text-muted-foreground print:hidden">
                Tableaux calculés depuis la balance de l'exercice.
                {{
                    referentiel === 'sycebnl'
                        ? 'Numérotation proposée, à confirmer avec votre expert-comptable.'
                        : 'Numérotation du modèle SYSCOHADA révisé (système normal).'
                }}
                Les notes rédigées sont enregistrées pour l'exercice affiché.
            </p>
        </template>
    </div>
</template>
