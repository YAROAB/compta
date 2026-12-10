<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Link2, Unlink } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import LettrageController from '@/actions/App/Http/Controllers/Comptabilite/LettrageController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/lettrage';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lettrage', href: index() }],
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
    montant: number;
    lettrage: string | null;
};

const props = defineProps<{
    comptes: Option[];
    tiers: Option[];
    filtres: { compte: number | null; tiers: number | null; toutes: boolean };
    lignes: Ligne[];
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
        toutes: props.filtres.toutes ? 1 : null,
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

const soldeNonLettre = computed(() =>
    props.lignes
        .filter((l) => !l.lettrage)
        .reduce((s, l) => s + centimes(l.montant), 0),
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
    <Head title="Lettrage" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4 pb-32">
        <Heading
            aide="lettrage"
            title="Lettrage"
            description="Rapprochez factures et règlements d'un compte de tiers : les lignes sélectionnées doivent se solder."
        />

        <p
            v-if="comptes.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucune écriture validée sur un compte lettrable.
        </p>

        <template v-else>
            <div class="grid gap-2 sm:grid-cols-2">
                <NativeSelect
                    aria-label="Compte"
                    :model-value="filtres.compte ? String(filtres.compte) : ''"
                    :options="comptes"
                    @update:model-value="
                        (v) => filtrer({ compte: v, tiers: null })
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
            <div class="flex items-center justify-between gap-2 text-sm">
                <label class="flex items-center gap-2">
                    <input
                        type="checkbox"
                        class="size-4"
                        :checked="filtres.toutes"
                        @change="
                            (e: Event) =>
                                filtrer({
                                    toutes: (e.target as HTMLInputElement)
                                        .checked
                                        ? 1
                                        : null,
                                })
                        "
                    />
                    Afficher les lignes lettrées
                </label>
                <span class="text-muted-foreground tabular-nums">
                    Non lettré : {{ sens(soldeNonLettre) }}
                </span>
            </div>

            <InputError :message="erreur" />

            <p
                v-if="lignes.length === 0"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Tout est lettré sur ce compte.
            </p>

            <ul v-else class="divide-y rounded-xl border">
                <li v-for="l in lignes" :key="l.id">
                    <div
                        :class="
                            cn(
                                'flex items-center gap-3 p-3',
                                !l.lettrage && peutLettrer && 'cursor-pointer',
                                selection.includes(l.id) && 'bg-primary/5',
                            )
                        "
                        @click="basculer(l)"
                    >
                        <input
                            v-if="!l.lettrage"
                            type="checkbox"
                            class="size-5 shrink-0"
                            :checked="selection.includes(l.id)"
                            :disabled="!peutLettrer"
                            :aria-label="`Sélectionner ${l.libelle}`"
                            @click.stop="basculer(l)"
                        />
                        <span
                            v-else
                            class="w-5 shrink-0 text-center font-mono text-xs font-semibold"
                        >
                            {{ l.lettrage }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm">
                                {{ l.libelle }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatDate(l.date) }} · {{ l.numero
                                }}{{ l.reference ? ` · ${l.reference}` : ''
                                }}{{ l.tiers ? ` · ${l.tiers}` : '' }}
                            </p>
                        </div>
                        <span
                            :class="
                                cn(
                                    'shrink-0 tabular-nums',
                                    l.montant < 0 &&
                                        'text-emerald-700 dark:text-emerald-400',
                                )
                            "
                        >
                            {{ sens(l.montant) }}
                        </span>
                        <Button
                            v-if="l.lettrage && peutLettrer"
                            variant="ghost"
                            size="sm"
                            :aria-label="`Délettrer ${l.lettrage}`"
                            @click.stop="delettrer(l.lettrage)"
                        >
                            <Unlink />
                        </Button>
                    </div>
                </li>
            </ul>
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
