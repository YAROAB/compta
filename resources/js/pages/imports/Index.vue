<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, LoaderCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import ImportController from '@/actions/App/Http/Controllers/Comptabilite/ImportController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { index, modele } from '@/routes/imports';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Import de données', href: index() }],
    },
});

type TypeImport = {
    value: string;
    label: string;
    description: string;
    colonnes: string[];
    demandeExercice: boolean;
    demandeDate: boolean;
    autorise: boolean;
};

const props = defineProps<{
    types: TypeImport[];
    exercices: Option[];
    typeInitial: string;
}>();

const type = ref(props.typeInitial);
const nomFichier = ref('');
const choisi = computed(() => props.types.find((t) => t.value === type.value));
</script>

<template>
    <Head title="Import de données" />

    <div class="mx-auto grid w-full max-w-2xl gap-6 p-4">
        <Heading
            aide="imports"
            title="Import de données"
            description="Reprenez vos données depuis Excel, un fichier CSV ou le FEC exporté par Sage ou Ciel. Rien n'est enregistré avant l'aperçu."
        />

        <details class="rounded-xl border bg-muted/30 p-3 text-sm">
            <summary class="cursor-pointer font-medium">
                Vous venez de Sage ?
            </summary>
            <div class="mt-2 grid gap-2 text-muted-foreground">
                <p>
                    Exportez vos données depuis Sage au format Excel ou texte,
                    puis importez-les ici dans cet ordre :
                </p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li>
                        <strong class="text-foreground">Plan de comptes</strong>
                        : seuls vos sous-comptes absents du plan OHADA sont
                        ajoutés.
                    </li>
                    <li>
                        <strong class="text-foreground">Tiers</strong> :
                        clients, fournisseurs et salariés, avec leur compte
                        collectif.
                    </li>
                    <li>
                        <strong class="text-foreground">
                            Balance ou écritures
                        </strong>
                        : la balance d'ouverture pour démarrer au premier jour
                        de l'exercice, la balance générale à une date pour
                        démarrer en cours d'année, les écritures pour reprendre
                        tout l'historique.
                    </li>
                    <li>
                        <strong class="text-foreground">Immobilisations</strong>
                        : le registre, pour continuer les amortissements.
                    </li>
                </ol>
                <p>
                    Les numéros complétés par des zéros (« 40110000 ») sont
                    rapprochés de vos comptes (« 4011 »), les en-têtes de
                    colonnes de Sage sont reconnus, et les journaux du fichier
                    qui n'existent pas encore ici (ACH, VTE, BQ1…) sont créés à
                    l'import.
                </p>
            </div>
        </details>

        <div
            class="grid gap-2 sm:grid-cols-2"
            role="radiogroup"
            aria-label="Données à importer"
        >
            <button
                v-for="t in types"
                :key="t.value"
                type="button"
                role="radio"
                :aria-checked="type === t.value"
                :disabled="!t.autorise"
                :class="
                    cn(
                        'rounded-xl border p-3 text-left text-sm transition-colors disabled:opacity-50',
                        type === t.value
                            ? 'border-primary bg-primary/5'
                            : 'hover:bg-muted/50',
                    )
                "
                @click="type = t.value"
            >
                <p class="font-medium">{{ t.label }}</p>
                <p class="text-muted-foreground">{{ t.description }}</p>
            </button>
        </div>

        <Form
            v-if="choisi"
            v-bind="ImportController.store.form()"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="type" :value="type" />
            <InputError :message="errors.type" />

            <div class="rounded-xl border bg-muted/30 p-3 text-sm">
                <p class="font-medium">Colonnes reconnues</p>
                <p class="text-muted-foreground">
                    {{ choisi.colonnes.join(' · ') }}
                </p>
                <a
                    :href="modele(choisi.value).url"
                    class="mt-2 inline-flex items-center gap-1 underline"
                >
                    <Download class="size-4" />Télécharger le modèle
                </a>
            </div>

            <div v-if="choisi.demandeExercice" class="grid gap-2">
                <Label for="exercice_id">Exercice</Label>
                <NativeSelect
                    id="exercice_id"
                    name="exercice_id"
                    :options="exercices"
                    :default-value="exercices.at(-1)?.value"
                    placeholder="Choisir l'exercice"
                />
                <p class="text-xs text-muted-foreground">
                    Les soldes sont repris au premier jour de l'exercice.
                </p>
                <InputError :message="errors.exercice_id" />
            </div>

            <div v-if="choisi.demandeDate" class="grid gap-2">
                <Label for="date">Date d'arrêté de la balance</Label>
                <Input
                    id="date"
                    name="date"
                    type="date"
                    required
                    class="sm:w-56"
                />
                <p class="text-xs text-muted-foreground">
                    Dernier jour couvert par la balance, par exemple le 30/06.
                    L'écriture de reprise est passée à cette date ; vous
                    saisissez ensuite à partir du lendemain.
                </p>
                <InputError :message="errors.date" />
            </div>

            <div class="grid gap-2">
                <Label for="fichier"
                    >Fichier (.xlsx, .csv ou .txt, 10 Mo au plus)</Label
                >
                <label
                    for="fichier"
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground hover:bg-muted/50"
                >
                    <FileSpreadsheet class="size-8" />
                    <span v-if="nomFichier" class="font-medium text-foreground">
                        {{ nomFichier }}
                    </span>
                    <span v-else>Choisir un fichier</span>
                </label>
                <input
                    id="fichier"
                    name="fichier"
                    type="file"
                    accept=".xlsx,.csv,.txt,.tsv"
                    class="sr-only"
                    @change="
                        nomFichier =
                            ($event.target as HTMLInputElement).files?.[0]
                                ?.name ?? ''
                    "
                />
                <InputError :message="errors.fichier" />
            </div>

            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing || !nomFichier || !choisi.autorise"
            >
                <LoaderCircle v-if="processing" class="animate-spin" />
                {{ processing ? 'Lecture…' : "Voir l'aperçu" }}
            </Button>
        </Form>
    </div>
</template>
