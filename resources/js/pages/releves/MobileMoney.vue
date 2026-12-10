<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { FileUp, LoaderCircle, NotebookPen, Smartphone } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import MobileMoneyController from '@/actions/App/Http/Controllers/Comptabilite/MobileMoneyController';
import CompteSelect from '@/components/CompteSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as ecritures } from '@/routes/ecritures';
import { index as pageJournaux } from '@/routes/journaux';
import { mobileMoney } from '@/routes/releves';
import type { CompteCompact, Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mobile money', href: mobileMoney() }],
    },
});

type Ligne = {
    id: number;
    date: string;
    libelle: string;
    reference: string | null;
    montant: number;
    frais: boolean;
    compte_id: number | null;
    tiers_id: string | null;
};

const props = defineProps<{
    operateurs: Option[];
    journaux: Option[];
    journal: number | null;
    aucunCompteMobileMoney: boolean;
    comptes: CompteCompact[];
    tiers: Option[];
    lignes: Ligne[];
    peutSaisir: boolean;
}>();

const page = usePage();
const erreurs = computed(() => page.props.errors as Record<string, string>);

const operateur = ref(props.operateurs[0]?.value ?? '');
const nomFichier = ref('');

function changerJournal(valeur: string) {
    router.get(
        mobileMoney({ query: { journal: valeur || null } }).url,
        {},
        { preserveState: false },
    );
}

/** Contrepartie de chaque ligne : un tiers ou, à défaut, un compte. */
const imputations = reactive<
    Record<number, { compte_id: number | null; tiers_id: string }>
>({});
const selection = ref<number[]>([]);

watch(
    () => props.lignes,
    (lignes) => {
        selection.value = [];

        for (const l of lignes) {
            imputations[l.id] = {
                compte_id: l.compte_id,
                tiers_id: l.tiers_id ?? '',
            };
        }
    },
    { immediate: true },
);

const imputee = (id: number) =>
    !!imputations[id]?.tiers_id || !!imputations[id]?.compte_id;

function basculer(id: number) {
    selection.value = selection.value.includes(id)
        ? selection.value.filter((s) => s !== id)
        : [...selection.value, id];
}

const toutesImputees = computed(() =>
    props.lignes.filter((l) => imputee(l.id)).map((l) => l.id),
);

/** Compte à appliquer d'un coup aux lignes cochées sans contrepartie. */
const compteGroupe = ref<number | null>(null);

function appliquerGroupe() {
    for (const id of selection.value) {
        if (!imputations[id].tiers_id) {
            imputations[id].compte_id = compteGroupe.value;
        }
    }
}

const pret = computed(
    () => selection.value.length > 0 && selection.value.every(imputee),
);

const enCours = ref(false);

function comptabiliser() {
    router.post(
        MobileMoneyController.comptabiliser().url,
        {
            journal_id: props.journal,
            lignes: selection.value.map((id) => ({
                id,
                compte_id: imputations[id].tiers_id
                    ? null
                    : imputations[id].compte_id,
                tiers_id: imputations[id].tiers_id || null,
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (enCours.value = true),
            onFinish: () => (enCours.value = false),
        },
    );
}

const signe = (v: number) =>
    `${v >= 0 ? '+' : '−'} ${formatMontant(Math.abs(v))}`;
</script>

<template>
    <Head title="Mobile money" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-4 pb-32">
        <Heading
            aide="mobile-money"
            title="Relevés mobile money"
            description="Importez le relevé exporté par l'opérateur, puis choisissez la contrepartie de chaque opération : les écritures sont créées au brouillard, à vérifier puis valider."
        />

        <Alert v-if="journaux.length === 0 || aucunCompteMobileMoney">
            <Smartphone />
            <AlertTitle>Journal mobile money</AlertTitle>
            <AlertDescription>
                Créez un journal de trésorerie rattaché au compte 552 « Monnaie
                électronique, téléphone portable » (un sous-compte par
                opérateur, par exemple 5521 Airtel Money).
                <Link :href="pageJournaux()" class="underline">Journaux</Link>
            </AlertDescription>
        </Alert>

        <template v-if="journaux.length">
            <div class="grid gap-2">
                <Label for="journal">Compte mobile money</Label>
                <NativeSelect
                    id="journal"
                    :model-value="journal ? String(journal) : ''"
                    :options="journaux"
                    @update:model-value="changerJournal"
                />
                <InputError :message="erreurs.journal_id" />
            </div>

            <Form
                v-if="peutSaisir"
                v-bind="MobileMoneyController.store.form()"
                class="grid gap-4 rounded-xl border p-4"
                v-slot="{ errors, processing }"
                reset-on-success
                @success="nomFichier = ''"
            >
                <input type="hidden" name="journal_id" :value="journal" />
                <div class="grid gap-2">
                    <Label for="operateur">Opérateur</Label>
                    <NativeSelect
                        id="operateur"
                        name="operateur"
                        v-model="operateur"
                        :options="operateurs"
                    />
                    <InputError :message="errors.operateur" />
                </div>
                <div class="grid gap-2">
                    <Label for="fichier">Relevé (CSV ou Excel)</Label>
                    <label
                        for="fichier"
                        class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground hover:bg-muted/50"
                    >
                        <FileUp class="size-8" />
                        <span
                            v-if="nomFichier"
                            class="font-medium text-foreground"
                        >
                            {{ nomFichier }}
                        </span>
                        <span v-else>Choisir le relevé exporté</span>
                    </label>
                    <input
                        id="fichier"
                        name="fichier"
                        type="file"
                        accept=".csv,.txt,.xlsx,text/csv"
                        class="sr-only"
                        @change="
                            nomFichier =
                                ($event.target as HTMLInputElement).files?.[0]
                                    ?.name ?? ''
                        "
                    />
                    <InputError :message="errors.fichier" />
                    <p class="text-xs text-muted-foreground">
                        Les opérations déjà importées sont ignorées, les
                        transactions échouées écartées et les frais séparés.
                    </p>
                </div>
                <Button
                    type="submit"
                    class="w-full sm:w-auto"
                    :disabled="processing || !nomFichier || !journal"
                >
                    <LoaderCircle v-if="processing" class="animate-spin" />
                    Importer
                </Button>
            </Form>

            <section class="grid gap-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-medium">
                        Opérations à comptabiliser ({{ lignes.length }})
                    </h2>
                    <Button
                        v-if="peutSaisir && toutesImputees.length"
                        variant="ghost"
                        size="sm"
                        @click="selection = toutesImputees"
                    >
                        Cocher les opérations prêtes
                    </Button>
                </div>

                <InputError
                    :message="
                        erreurs.lignes ??
                        Object.entries(erreurs).find(([c]) =>
                            c.startsWith('lignes.'),
                        )?.[1]
                    "
                />

                <p
                    v-if="lignes.length === 0"
                    class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    Aucune opération en attente sur ce compte.
                </p>

                <ul v-else class="divide-y rounded-xl border">
                    <li
                        v-for="l in lignes"
                        :key="l.id"
                        :class="
                            cn(
                                'grid gap-2 p-3',
                                selection.includes(l.id) && 'bg-primary/5',
                            )
                        "
                    >
                        <div class="flex items-start gap-3">
                            <input
                                v-if="peutSaisir"
                                type="checkbox"
                                class="mt-0.5 size-5 shrink-0"
                                :checked="selection.includes(l.id)"
                                :aria-label="`Sélectionner ${l.libelle}`"
                                @change="basculer(l.id)"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm break-words">
                                    {{ l.libelle }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ formatDate(l.date)
                                    }}{{
                                        l.reference ? ` · ${l.reference}` : ''
                                    }}
                                </p>
                            </div>
                            <span
                                :class="
                                    cn(
                                        'shrink-0 text-sm tabular-nums',
                                        l.montant > 0 &&
                                            'text-emerald-700 dark:text-emerald-400',
                                    )
                                "
                            >
                                {{ signe(l.montant) }}
                            </span>
                        </div>
                        <div
                            v-if="peutSaisir && imputations[l.id]"
                            class="grid gap-2 sm:grid-cols-2"
                        >
                            <NativeSelect
                                v-if="tiers.length"
                                :aria-label="`Tiers de ${l.libelle}`"
                                v-model="imputations[l.id].tiers_id"
                                :options="tiers"
                                placeholder="Sans tiers"
                            />
                            <CompteSelect
                                v-if="!imputations[l.id].tiers_id"
                                v-model="imputations[l.id].compte_id"
                                :comptes="comptes"
                                :aria-label="`Compte de ${l.libelle}`"
                            />
                        </div>
                    </li>
                </ul>

                <Link
                    :href="
                        ecritures({
                            query: { statut: 'brouillard', journal },
                        })
                    "
                    class="text-sm text-muted-foreground underline"
                >
                    Écritures générées au brouillard, à valider
                </Link>
            </section>
        </template>
    </div>

    <div
        v-if="peutSaisir && selection.length"
        class="fixed inset-x-0 bottom-0 z-20 border-t bg-background/95 p-3 backdrop-blur"
    >
        <div class="mx-auto grid max-w-4xl gap-2">
            <div class="flex items-center gap-2">
                <div class="min-w-0 flex-1">
                    <CompteSelect
                        v-model="compteGroupe"
                        :comptes="comptes"
                        aria-label="Compte pour la sélection"
                    />
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!compteGroupe"
                    @click="appliquerGroupe"
                >
                    Appliquer
                </Button>
            </div>
            <div class="flex items-center gap-3">
                <p class="flex-1 text-sm">
                    {{ selection.length }} opération(s)
                    <span v-if="!pret" class="text-destructive">
                        · contrepartie manquante
                    </span>
                </p>
                <Button :disabled="!pret || enCours" @click="comptabiliser">
                    <NotebookPen />Créer les écritures
                </Button>
            </div>
        </div>
    </div>
</template>
