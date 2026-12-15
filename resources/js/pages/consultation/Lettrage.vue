<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Link2, Unlink } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import LettrageController from '@/actions/App/Http/Controllers/Comptabilite/LettrageController';
import CompteSelect from '@/components/CompteSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as ecriture } from '@/routes/ecritures';
import { index } from '@/routes/lettrage';
import type { CompteCompact, Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Interrogation et lettrage', href: index() }],
    },
});

type Ligne = {
    id: number;
    ecriture_id: number;
    date: string;
    numero: string | null;
    reference: string | null;
    libelle: string;
    tiers: string | null;
    tiers_id: number | null;
    debit: number;
    credit: number;
    montant: number;
    lettrage: string | null;
};

const props = defineProps<{
    comptes: CompteCompact[];
    compte: {
        id: number;
        numero: string;
        libelle: string;
        lettrable: boolean;
    } | null;
    tiers: Option[];
    filtres: {
        compte: number | null;
        tiers: number | null;
        etat: 'non' | 'toutes' | 'lettrees';
    };
    lignes: Ligne[];
    totaux: { debit: number; credit: number };
    /** Plus de lignes que la limite affichée. */
    tronque: boolean;
    peutLettrer: boolean;
}>();

const page = usePage();
const erreur = computed(
    () => (page.props.errors as Record<string, string>).lignes,
);

const { appliquer } = useFiltres(index().url);

function filtrer(changement: Record<string, string | number | null>) {
    appliquer({
        compte: props.filtres.compte,
        tiers: props.filtres.tiers,
        etat: props.filtres.etat === 'non' ? null : props.filtres.etat,
        ...changement,
    });
}

const selection = ref<number[]>([]);
watch(
    () => props.lignes,
    () => (selection.value = []),
);

function basculer(ligne: Ligne) {
    if (!props.peutLettrer || ligne.lettrage) {
        return;
    }

    selection.value = selection.value.includes(ligne.id)
        ? selection.value.filter((id) => id !== ligne.id)
        : [...selection.value, ligne.id];
}

const centimes = (v: number) => Math.round(v * 100);

const solde = computed(() =>
    props.lignes
        .filter((l) => selection.value.includes(l.id))
        .reduce((s, l) => s + centimes(l.montant), 0),
);

const etats = [
    { valeur: 'non', libelle: 'Non lettrées' },
    { valeur: 'toutes', libelle: 'Toutes' },
    { valeur: 'lettrees', libelle: 'Lettrées' },
] as const;

/** Solde après chaque ligne affichée, en centimes. */
const progressif = computed(() => {
    let cumul = 0;

    return props.lignes.map((l) => (cumul += centimes(l.montant)));
});

const soldeTotal = computed(
    () => centimes(props.totaux.debit) - centimes(props.totaux.credit),
);

const possible = computed(
    () => selection.value.length >= 2 && solde.value === 0,
);

const enCours = ref(false);

function lettrer() {
    router.post(
        LettrageController.store().url,
        { lignes: selection.value },
        {
            preserveScroll: true,
            onStart: () => (enCours.value = true),
            onFinish: () => (enCours.value = false),
        },
    );
}

function delettrer(code: string) {
    if (props.filtres.compte) {
        router.delete(
            LettrageController.destroy([props.filtres.compte, code]).url,
            { preserveScroll: true },
        );
    }
}

const sens = (v: number) =>
    `${formatMontant(Math.abs(v))} ${v >= 0 ? 'D' : 'C'}`;
</script>

<template>
    <Head title="Interrogation et lettrage" />

    <div class="mx-auto grid w-full max-w-5xl gap-4 p-4 pb-32">
        <Heading
            aide="lettrage"
            title="Interrogation et lettrage"
            description="Consultez les mouvements d'un compte et rapprochez factures et règlements : les lignes sélectionnées doivent se solder."
        />

        <p
            v-if="comptes.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucune écriture validée à consulter.
        </p>

        <template v-else>
            <div class="grid gap-2 sm:grid-cols-2">
                <CompteSelect
                    id="compte"
                    :model-value="filtres.compte"
                    :comptes="comptes"
                    @update:model-value="
                        (v) => v && filtrer({ compte: v, tiers: null })
                    "
                />
                <NativeSelect
                    v-if="tiers.length"
                    aria-label="Tiers"
                    :model-value="filtres.tiers ? String(filtres.tiers) : ''"
                    :options="tiers"
                    placeholder="Tous les tiers"
                    @update:model-value="(v) => filtrer({ tiers: v })"
                />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="flex gap-1 rounded-lg bg-muted p-1 text-sm">
                    <button
                        v-for="e in etats"
                        :key="e.valeur"
                        type="button"
                        :aria-pressed="filtres.etat === e.valeur"
                        :class="
                            cn(
                                'rounded-md px-3 py-1',
                                filtres.etat === e.valeur
                                    ? 'bg-background font-medium shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )
                        "
                        @click="
                            filtrer({
                                etat: e.valeur === 'non' ? null : e.valeur,
                            })
                        "
                    >
                        {{ e.libelle }}
                    </button>
                </nav>
                <dl class="flex gap-4 text-sm tabular-nums">
                    <div>
                        <dt class="text-xs text-muted-foreground">Débit</dt>
                        <dd>{{ formatMontant(totaux.debit) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Crédit</dt>
                        <dd>{{ formatMontant(totaux.credit) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Solde</dt>
                        <dd class="font-medium">
                            {{ sens(soldeTotal / 100) }}
                        </dd>
                    </div>
                </dl>
            </div>

            <p
                v-if="compte && !compte.lettrable"
                class="text-sm text-muted-foreground"
            >
                Ce compte se consulte mais ne se lettre pas. Le lettrage
                s'active compte par compte dans le plan comptable.
            </p>

            <InputError :message="erreur" />

            <p
                v-if="lignes.length === 0"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                {{
                    filtres.etat === 'non' && compte?.lettrable
                        ? 'Tout est lettré sur ce compte.'
                        : 'Aucun mouvement à afficher.'
                }}
            </p>

            <div v-else class="rounded-xl border">
                <div
                    class="hidden grid-cols-[1.25rem_5.5rem_minmax(0,1fr)_7rem_7rem_8rem_2.25rem] gap-3 rounded-t-xl border-b bg-muted/50 px-3 py-2 text-xs font-medium text-muted-foreground md:grid"
                >
                    <span></span>
                    <span>Date</span>
                    <span>Pièce et libellé</span>
                    <span class="text-right">Débit</span>
                    <span class="text-right">Crédit</span>
                    <span class="text-right">Solde</span>
                    <span></span>
                </div>
                <ul class="divide-y">
                    <li
                        v-for="(l, i) in lignes"
                        :key="l.id"
                        :class="
                            cn(
                                'grid grid-cols-[1.25rem_minmax(0,1fr)_auto] items-center gap-3 p-3 md:grid-cols-[1.25rem_5.5rem_minmax(0,1fr)_7rem_7rem_8rem_2.25rem] md:py-2',
                                !l.lettrage && peutLettrer && 'cursor-pointer',
                                selection.includes(l.id) && 'bg-primary/5',
                            )
                        "
                        @click="basculer(l)"
                    >
                        <input
                            v-if="!l.lettrage && peutLettrer"
                            type="checkbox"
                            class="size-5 shrink-0 md:size-4"
                            :checked="selection.includes(l.id)"
                            :aria-label="`Sélectionner ${l.libelle}`"
                            @click.stop="basculer(l)"
                        />
                        <span
                            v-else
                            class="text-center font-mono text-xs font-semibold"
                        >
                            {{ l.lettrage }}
                        </span>
                        <span
                            class="text-sm text-muted-foreground tabular-nums max-md:hidden"
                        >
                            {{ formatDate(l.date) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm">{{ l.libelle }}</p>
                            <p class="truncate text-xs text-muted-foreground">
                                <span class="md:hidden">
                                    {{ formatDate(l.date) }} ·
                                </span>
                                <Link
                                    :href="ecriture(l.ecriture_id)"
                                    class="underline-offset-4 hover:underline"
                                    @click.stop
                                >
                                    {{ l.numero }}
                                </Link>
                                {{ l.reference ? ` · ${l.reference}` : ''
                                }}{{ l.tiers ? ` · ${l.tiers}` : '' }}
                            </p>
                        </div>
                        <span
                            :class="
                                cn(
                                    'shrink-0 text-right tabular-nums md:hidden',
                                    l.montant < 0 &&
                                        'text-emerald-700 dark:text-emerald-400',
                                )
                            "
                        >
                            {{ sens(l.montant) }}
                        </span>
                        <span class="text-right tabular-nums max-md:hidden">
                            {{ l.debit ? formatMontant(l.debit) : '' }}
                        </span>
                        <span class="text-right tabular-nums max-md:hidden">
                            {{ l.credit ? formatMontant(l.credit) : '' }}
                        </span>
                        <span
                            class="text-right text-sm text-muted-foreground tabular-nums max-md:hidden"
                        >
                            {{ sens(progressif[i] / 100) }}
                        </span>
                        <span class="max-md:hidden">
                            <Button
                                v-if="l.lettrage && peutLettrer"
                                variant="ghost"
                                size="sm"
                                :aria-label="`Délettrer ${l.lettrage}`"
                                @click.stop="delettrer(l.lettrage)"
                            >
                                <Unlink />
                            </Button>
                        </span>
                    </li>
                </ul>
            </div>

            <p v-if="tronque" class="text-sm text-muted-foreground">
                Seules les {{ lignes.length }} premières lignes sont affichées ;
                les totaux portent sur l'ensemble. Filtrez par tiers ou par état
                pour réduire la liste.
            </p>
        </template>
    </div>

    <div
        v-if="peutLettrer && selection.length"
        class="fixed inset-x-0 bottom-0 z-20 border-t bg-background/95 p-3 backdrop-blur"
    >
        <div class="mx-auto flex max-w-4xl items-center gap-3">
            <div class="flex-1 text-sm">
                <p>{{ selection.length }} ligne(s) sélectionnée(s)</p>
                <p
                    :class="
                        cn(
                            'tabular-nums',
                            solde === 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-destructive',
                        )
                    "
                >
                    {{ solde === 0 ? 'Soldé' : `Écart ${sens(solde / 100)}` }}
                </p>
            </div>
            <Button :disabled="!possible || enCours" @click="lettrer">
                <Link2 />Lettrer
            </Button>
        </div>
    </div>
</template>
