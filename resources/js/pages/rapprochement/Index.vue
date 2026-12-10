<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Check,
    CheckCheck,
    FileSpreadsheet,
    Link2,
    Trash2,
    Unlink,
    Upload,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import RapprochementController from '@/actions/App/Http/Controllers/Comptabilite/RapprochementController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFiltres } from '@/composables/useFiltres';
import { formatDate, formatMontant } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as ecriture } from '@/routes/ecritures';
import { index } from '@/routes/rapprochement';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Rapprochement bancaire', href: index() }],
    },
});

type LigneReleve = {
    id: number;
    date: string;
    libelle: string;
    reference: string | null;
    montant: number;
};

type LigneEcriture = LigneReleve & {
    ecriture_id: number;
    numero: string | null;
};

type Proposition = {
    ligne_releve_id: number;
    ligne_ecriture_id: number;
    ecart_jours: number;
    score: number;
};

const props = defineProps<{
    comptes: Option[];
    compte: number | null;
    releves: {
        id: number;
        source: string;
        fichier: string | null;
        date_debut: string;
        date_fin: string;
        solde_final: number | null;
        nombre_lignes: number;
        nombre_doublons: number;
    }[];
    lignesReleve: LigneReleve[];
    lignesEcriture: LigneEcriture[];
    propositions: Proposition[];
    rapproches: {
        id: number;
        automatique: boolean;
        releve: { date: string; libelle: string; montant: number }[];
        ecritures: {
            ecriture_id: number;
            numero: string | null;
            date: string;
        }[];
    }[];
    etat: {
        date: string;
        solde_comptable: number;
        suspens_comptables: number;
        suspens_bancaires: number;
        solde_rapproche: number;
        solde_releve: number | null;
        ecart: number | null;
    } | null;
    peutSaisir: boolean;
}>();

const page = usePage();
const erreur = computed(
    () => (page.props.errors as Record<string, string>).rapprochement,
);

const { appliquer } = useFiltres(index().url);

const centimes = (v: number) => Math.round(v * 100);
const signe = (v: number) =>
    `${v < 0 ? '−' : '+'} ${formatMontant(Math.abs(v))}`;

const releveParId = computed(
    () => new Map(props.lignesReleve.map((l) => [l.id, l])),
);
const ecritureParId = computed(
    () => new Map(props.lignesEcriture.map((l) => [l.id, l])),
);
const propositions = computed(() =>
    props.propositions.filter(
        (p) =>
            releveParId.value.has(p.ligne_releve_id) &&
            ecritureParId.value.has(p.ligne_ecriture_id),
    ),
);

const nomFichier = ref('');
const importOuvert = ref(props.releves.length === 0);

const selReleve = ref<number[]>([]);
const selEcriture = ref<number[]>([]);
watch(
    () => [props.lignesReleve, props.lignesEcriture],
    () => {
        selReleve.value = [];
        selEcriture.value = [];
    },
);

function basculer(cote: 'releve' | 'ecriture', id: number) {
    if (!props.peutSaisir) {
        return;
    }

    const liste = cote === 'releve' ? selReleve : selEcriture;
    liste.value = liste.value.includes(id)
        ? liste.value.filter((x) => x !== id)
        : [...liste.value, id];
}

const ecart = computed(
    () =>
        selReleve.value.reduce(
            (s, id) => s + centimes(releveParId.value.get(id)?.montant ?? 0),
            0,
        ) -
        selEcriture.value.reduce(
            (s, id) => s + centimes(ecritureParId.value.get(id)?.montant ?? 0),
            0,
        ),
);

const enCours = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (enCours.value = true),
    onFinish: () => (enCours.value = false),
};

function rapprocher() {
    router.post(
        RapprochementController.rapprocher().url,
        {
            lignes_releve: selReleve.value,
            lignes_ecriture: selEcriture.value,
        },
        options,
    );
}

function accepter(paires: Proposition[]) {
    router.post(
        RapprochementController.accepter().url,
        {
            paires: paires.map((p) => ({
                ligne_releve_id: p.ligne_releve_id,
                ligne_ecriture_id: p.ligne_ecriture_id,
            })),
        },
        options,
    );
}

function defaire(id: number) {
    router.delete(RapprochementController.defaire(id).url, options);
}

function supprimerReleve(id: number) {
    router.delete(RapprochementController.supprimerReleve(id).url, options);
}
</script>

<template>
    <Head title="Rapprochement bancaire" />

    <div class="mx-auto grid w-full max-w-5xl grid-cols-1 gap-4 p-4 pb-32">
        <Heading
            aide="rapprochement"
            title="Rapprochement bancaire"
            description="Importez le relevé de la banque et pointez ses opérations avec la comptabilité du compte."
        />

        <p
            v-if="comptes.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucun compte de trésorerie (classe 5) dans le plan comptable.
        </p>

        <template v-else>
            <NativeSelect
                aria-label="Compte de trésorerie"
                :model-value="compte ? String(compte) : ''"
                :options="comptes"
                @update:model-value="(v) => appliquer({ compte: v })"
            />

            <!-- Import du relevé -->
            <section v-if="peutSaisir" class="rounded-xl border">
                <button
                    type="button"
                    class="flex w-full items-center gap-2 p-3 text-left text-sm font-medium"
                    :aria-expanded="importOuvert"
                    @click="importOuvert = !importOuvert"
                >
                    <Upload class="size-4" />
                    Importer un relevé
                </button>
                <Form
                    v-if="importOuvert"
                    v-bind="RapprochementController.importer.form()"
                    class="grid gap-3 border-t p-3"
                    v-slot="{ errors, processing }"
                    @success="
                        nomFichier = '';
                        importOuvert = false;
                    "
                >
                    <input
                        type="hidden"
                        name="compte_id"
                        :value="compte ?? ''"
                    />
                    <label
                        for="fichier"
                        class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-5 text-center text-sm text-muted-foreground hover:bg-muted/50"
                    >
                        <FileSpreadsheet class="size-7" />
                        <span
                            v-if="nomFichier"
                            class="font-medium text-foreground"
                        >
                            {{ nomFichier }}
                        </span>
                        <span v-else>
                            Relevé CSV ou Excel (.xlsx) exporté de la banque
                        </span>
                    </label>
                    <input
                        id="fichier"
                        name="fichier"
                        type="file"
                        accept=".csv,.txt,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="sr-only"
                        @change="
                            nomFichier =
                                ($event.target as HTMLInputElement).files?.[0]
                                    ?.name ?? ''
                        "
                    />
                    <InputError :message="errors.fichier ?? errors.compte_id" />
                    <div class="grid gap-1">
                        <Label for="solde_final">
                            Solde de fin du relevé (facultatif)
                        </Label>
                        <Input
                            id="solde_final"
                            name="solde_final"
                            inputmode="decimal"
                            placeholder="ex. 1 364 000 ; négatif si découvert"
                        />
                        <InputError :message="errors.solde_final" />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Colonnes reconnues : Date, Libellé, Référence, Débit et
                        Crédit (ou Montant). Une opération déjà importée est
                        ignorée.
                    </p>
                    <Button :disabled="processing || !nomFichier">
                        <Upload />Importer
                    </Button>
                </Form>
            </section>

            <p
                v-if="releves.length === 0"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Aucun relevé importé pour ce compte.
            </p>

            <template v-else>
                <!-- État de rapprochement -->
                <section
                    v-if="etat"
                    class="grid gap-1 rounded-xl border p-3 text-sm"
                >
                    <h2 class="mb-1 font-medium">
                        État au {{ formatDate(etat.date) }}
                    </h2>
                    <div class="flex justify-between gap-2">
                        <span>Solde comptable</span>
                        <span class="tabular-nums">{{
                            signe(etat.solde_comptable)
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between gap-2 text-muted-foreground"
                    >
                        <span>Opérations comptables non relevées</span>
                        <span class="tabular-nums">{{
                            signe(-etat.suspens_comptables)
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between gap-2 text-muted-foreground"
                    >
                        <span>Opérations du relevé non comptabilisées</span>
                        <span class="tabular-nums">{{
                            signe(etat.suspens_bancaires)
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between gap-2 border-t pt-1 font-medium"
                    >
                        <span>Solde rapproché</span>
                        <span class="tabular-nums">{{
                            signe(etat.solde_rapproche)
                        }}</span>
                    </div>
                    <template v-if="etat.solde_releve !== null">
                        <div class="flex justify-between gap-2">
                            <span>Solde du relevé</span>
                            <span class="tabular-nums">{{
                                signe(etat.solde_releve)
                            }}</span>
                        </div>
                        <p
                            :class="
                                cn(
                                    'mt-1 rounded-md px-2 py-1 text-center',
                                    etat.ecart === 0
                                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400'
                                        : 'bg-destructive/10 text-destructive',
                                )
                            "
                        >
                            {{
                                etat.ecart === 0
                                    ? 'Rapprochement équilibré'
                                    : `Écart à analyser : ${signe(etat.ecart ?? 0)}`
                            }}
                        </p>
                    </template>
                </section>

                <InputError :message="erreur" />

                <!-- Propositions -->
                <section
                    v-if="propositions.length"
                    class="grid grid-cols-1 gap-2"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-medium">
                            Propositions ({{ propositions.length }})
                        </h2>
                        <Button
                            v-if="peutSaisir"
                            size="sm"
                            :disabled="enCours"
                            @click="accepter(propositions)"
                        >
                            <CheckCheck />Tout accepter
                        </Button>
                    </div>
                    <ul class="divide-y rounded-xl border">
                        <li
                            v-for="p in propositions"
                            :key="`${p.ligne_releve_id}-${p.ligne_ecriture_id}`"
                            class="flex items-center gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="truncate">
                                    {{
                                        releveParId.get(p.ligne_releve_id)
                                            ?.libelle
                                    }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    ↔
                                    {{
                                        ecritureParId.get(p.ligne_ecriture_id)
                                            ?.numero
                                    }}
                                    ·
                                    {{
                                        ecritureParId.get(p.ligne_ecriture_id)
                                            ?.libelle
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        formatDate(
                                            releveParId.get(p.ligne_releve_id)!
                                                .date,
                                        )
                                    }}
                                    <template v-if="p.ecart_jours">
                                        · {{ p.ecart_jours }} j d'écart
                                    </template>
                                </p>
                            </div>
                            <span class="shrink-0 tabular-nums">
                                {{
                                    signe(
                                        releveParId.get(p.ligne_releve_id)!
                                            .montant,
                                    )
                                }}
                            </span>
                            <Button
                                v-if="peutSaisir"
                                variant="outline"
                                size="sm"
                                :disabled="enCours"
                                aria-label="Accepter"
                                @click="accepter([p])"
                            >
                                <Check />
                            </Button>
                        </li>
                    </ul>
                </section>

                <!-- Pointage manuel -->
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <section class="grid grid-cols-1 content-start gap-2">
                        <h2 class="font-medium">
                            Relevé non rapproché ({{ lignesReleve.length }})
                        </h2>
                        <p
                            v-if="lignesReleve.length === 0"
                            class="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground"
                        >
                            Tout le relevé est rapproché.
                        </p>
                        <ul v-else class="divide-y rounded-xl border">
                            <li
                                v-for="l in lignesReleve"
                                :key="l.id"
                                :class="
                                    cn(
                                        'flex items-center gap-3 p-3',
                                        peutSaisir && 'cursor-pointer',
                                        selReleve.includes(l.id) &&
                                            'bg-primary/5',
                                    )
                                "
                                @click="basculer('releve', l.id)"
                            >
                                <input
                                    v-if="peutSaisir"
                                    type="checkbox"
                                    class="size-5 shrink-0"
                                    :checked="selReleve.includes(l.id)"
                                    :aria-label="`Sélectionner ${l.libelle}`"
                                    @click.stop="basculer('releve', l.id)"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm">
                                        {{ l.libelle }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ formatDate(l.date)
                                        }}{{
                                            l.reference
                                                ? ` · ${l.reference}`
                                                : ''
                                        }}
                                    </p>
                                </div>
                                <span
                                    :class="
                                        cn(
                                            'shrink-0 tabular-nums',
                                            l.montant > 0 &&
                                                'text-emerald-700 dark:text-emerald-400',
                                        )
                                    "
                                >
                                    {{ signe(l.montant) }}
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section class="grid grid-cols-1 content-start gap-2">
                        <h2 class="font-medium">
                            Comptabilité non rapprochée ({{
                                lignesEcriture.length
                            }})
                        </h2>
                        <p
                            v-if="lignesEcriture.length === 0"
                            class="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground"
                        >
                            Toutes les écritures validées sont rapprochées.
                        </p>
                        <ul v-else class="divide-y rounded-xl border">
                            <li
                                v-for="l in lignesEcriture"
                                :key="l.id"
                                :class="
                                    cn(
                                        'flex items-center gap-3 p-3',
                                        peutSaisir && 'cursor-pointer',
                                        selEcriture.includes(l.id) &&
                                            'bg-primary/5',
                                    )
                                "
                                @click="basculer('ecriture', l.id)"
                            >
                                <input
                                    v-if="peutSaisir"
                                    type="checkbox"
                                    class="size-5 shrink-0"
                                    :checked="selEcriture.includes(l.id)"
                                    :aria-label="`Sélectionner ${l.libelle}`"
                                    @click.stop="basculer('ecriture', l.id)"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm">
                                        {{ l.libelle }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ formatDate(l.date) }} ·
                                        <Link
                                            :href="ecriture(l.ecriture_id)"
                                            class="underline-offset-2 hover:underline"
                                            @click.stop
                                        >
                                            {{ l.numero }}
                                        </Link>
                                    </p>
                                </div>
                                <span
                                    :class="
                                        cn(
                                            'shrink-0 tabular-nums',
                                            l.montant > 0 &&
                                                'text-emerald-700 dark:text-emerald-400',
                                        )
                                    "
                                >
                                    {{ signe(l.montant) }}
                                </span>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Rapprochements récents -->
                <section
                    v-if="rapproches.length"
                    class="grid grid-cols-1 gap-2"
                >
                    <h2 class="font-medium">Rapprochements récents</h2>
                    <ul class="divide-y rounded-xl border">
                        <li
                            v-for="r in rapproches"
                            :key="r.id"
                            class="flex items-center gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1 text-sm">
                                <p
                                    v-for="(l, i) in r.releve"
                                    :key="i"
                                    class="truncate"
                                >
                                    {{ formatDate(l.date) }} · {{ l.libelle }}
                                    <span class="tabular-nums">{{
                                        signe(l.montant)
                                    }}</span>
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    ↔
                                    {{
                                        r.ecritures
                                            .map((e) => e.numero)
                                            .join(', ')
                                    }}
                                    {{ r.automatique ? '· proposé' : '' }}
                                </p>
                            </div>
                            <Button
                                v-if="peutSaisir"
                                variant="ghost"
                                size="sm"
                                aria-label="Annuler le rapprochement"
                                :disabled="enCours"
                                @click="defaire(r.id)"
                            >
                                <Unlink />
                            </Button>
                        </li>
                    </ul>
                </section>

                <!-- Relevés importés -->
                <section class="grid grid-cols-1 gap-2">
                    <h2 class="font-medium">Relevés importés</h2>
                    <ul class="divide-y rounded-xl border">
                        <li
                            v-for="r in releves"
                            :key="r.id"
                            class="flex items-center gap-3 p-3 text-sm"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate">
                                    {{ formatDate(r.date_debut) }} →
                                    {{ formatDate(r.date_fin) }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ r.fichier ?? r.source }} ·
                                    {{ r.nombre_lignes }} opération(s){{
                                        r.nombre_doublons
                                            ? `, ${r.nombre_doublons} déjà connue(s)`
                                            : ''
                                    }}
                                </p>
                            </div>
                            <span
                                v-if="r.solde_final !== null"
                                class="shrink-0 tabular-nums"
                            >
                                {{ signe(r.solde_final) }}
                            </span>
                            <Button
                                v-if="peutSaisir"
                                variant="ghost"
                                size="sm"
                                aria-label="Supprimer le relevé"
                                :disabled="enCours"
                                @click="supprimerReleve(r.id)"
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    </ul>
                </section>
            </template>
        </template>
    </div>

    <div
        v-if="peutSaisir && (selReleve.length || selEcriture.length)"
        class="fixed inset-x-0 bottom-0 z-20 border-t bg-background/95 p-3 backdrop-blur"
    >
        <div class="mx-auto flex max-w-5xl items-center gap-3">
            <div class="flex-1 text-sm">
                <p>
                    {{ selReleve.length }} relevé ·
                    {{ selEcriture.length }} comptabilité
                </p>
                <p
                    :class="
                        cn(
                            'tabular-nums',
                            ecart === 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-destructive',
                        )
                    "
                >
                    {{
                        ecart === 0
                            ? 'Montants concordants'
                            : `Écart ${signe(ecart / 100)}`
                    }}
                </p>
            </div>
            <Button
                :disabled="
                    enCours ||
                    ecart !== 0 ||
                    !selReleve.length ||
                    !selEcriture.length
                "
                @click="rapprocher"
            >
                <Link2 />Rapprocher
            </Button>
        </div>
    </div>
</template>
