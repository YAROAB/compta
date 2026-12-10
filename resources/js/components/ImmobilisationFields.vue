<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from '@/types';

export type CompteActif = Option & {
    amortissement: string | null;
    dotation: string | null;
};

export type ImmobilisationFormulaire = {
    id: number;
    code: string;
    libelle: string;
    localisation: string | null;
    compte_id: string;
    compte_amortissement_id: string;
    compte_dotation_id: string;
    mode: string;
    duree: number | null;
    date_acquisition: string;
    date_mise_en_service: string;
    valeur_origine: number;
    valeur_residuelle: number;
};

const props = defineProps<{
    immobilisation?: ImmobilisationFormulaire;
    verrouille?: boolean;
    errors: Record<string, string>;
    comptesActif: CompteActif[];
    comptesAmortissement: Option[];
    comptesDotation: Option[];
    modes: Option[];
}>();

const compte = ref(props.immobilisation?.compte_id ?? '');
const amortissement = ref(props.immobilisation?.compte_amortissement_id ?? '');
const dotation = ref(props.immobilisation?.compte_dotation_id ?? '');
const mode = ref(props.immobilisation?.mode ?? 'lineaire');
const amortissable = computed(() => mode.value !== 'non_amortissable');

// Les comptes d'amortissement et de dotation suivent le compte d'actif.
watch(compte, (id) => {
    const choisi = props.comptesActif.find((c) => c.value === id);

    amortissement.value = choisi?.amortissement ?? '';
    dotation.value = choisi?.dotation ?? '';

    // Terrains (22) : non amortissables par défaut.
    if (choisi?.label.startsWith('22')) {
        mode.value = 'non_amortissable';
    }
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <p
            v-if="verrouille"
            class="rounded-lg bg-muted p-3 text-sm text-muted-foreground sm:col-span-2"
        >
            Des écritures existent pour ce bien : seuls le code, la désignation
            et la localisation restent modifiables.
        </p>
        <div class="grid gap-2">
            <Label for="code">Code</Label>
            <Input
                id="code"
                name="code"
                :default-value="immobilisation?.code"
                placeholder="Ex. MAT-2026-001"
                maxlength="30"
                required
                autofocus
            />
            <InputError :message="errors.code" />
        </div>
        <div class="grid gap-2">
            <Label for="localisation">Localisation</Label>
            <Input
                id="localisation"
                name="localisation"
                :default-value="immobilisation?.localisation ?? ''"
                placeholder="Ex. Siège, Niamey"
            />
            <InputError :message="errors.localisation" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="libelle">Désignation</Label>
            <Input
                id="libelle"
                name="libelle"
                :default-value="immobilisation?.libelle"
                placeholder="Ex. Véhicule Toyota Hilux"
                required
            />
            <InputError :message="errors.libelle" />
        </div>

        <fieldset :disabled="verrouille" class="contents">
            <div class="grid gap-2 sm:col-span-2">
                <Label for="compte_id">Compte d'immobilisation</Label>
                <NativeSelect
                    id="compte_id"
                    v-model="compte"
                    name="compte_id"
                    :options="comptesActif"
                    placeholder="Choisir un compte 21 à 24"
                    required
                />
                <InputError :message="errors.compte_id" />
            </div>
            <div class="grid gap-2">
                <Label for="date_acquisition">Date d'acquisition</Label>
                <Input
                    id="date_acquisition"
                    name="date_acquisition"
                    type="date"
                    :default-value="immobilisation?.date_acquisition"
                    required
                />
                <InputError :message="errors.date_acquisition" />
            </div>
            <div class="grid gap-2">
                <Label for="date_mise_en_service">Mise en service</Label>
                <Input
                    id="date_mise_en_service"
                    name="date_mise_en_service"
                    type="date"
                    :default-value="immobilisation?.date_mise_en_service"
                    required
                />
                <InputError :message="errors.date_mise_en_service" />
            </div>
            <div class="grid gap-2">
                <Label for="valeur_origine">Valeur d'origine (HT)</Label>
                <Input
                    id="valeur_origine"
                    name="valeur_origine"
                    inputmode="decimal"
                    :default-value="immobilisation?.valeur_origine"
                    required
                />
                <InputError :message="errors.valeur_origine" />
            </div>
            <div class="grid gap-2">
                <Label for="valeur_residuelle">Valeur résiduelle</Label>
                <Input
                    id="valeur_residuelle"
                    name="valeur_residuelle"
                    inputmode="decimal"
                    :default-value="immobilisation?.valeur_residuelle ?? 0"
                />
                <InputError :message="errors.valeur_residuelle" />
            </div>
            <div class="grid gap-2">
                <Label for="mode">Mode d'amortissement</Label>
                <NativeSelect
                    id="mode"
                    v-model="mode"
                    name="mode"
                    :options="modes"
                    required
                />
                <InputError :message="errors.mode" />
            </div>
            <div v-if="amortissable" class="grid gap-2">
                <Label for="duree">Durée (années)</Label>
                <Input
                    id="duree"
                    name="duree"
                    type="number"
                    min="1"
                    max="100"
                    :default-value="immobilisation?.duree ?? undefined"
                    required
                />
                <InputError :message="errors.duree" />
            </div>
            <template v-if="amortissable">
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="compte_amortissement_id">
                        Compte d'amortissement
                    </Label>
                    <NativeSelect
                        id="compte_amortissement_id"
                        v-model="amortissement"
                        name="compte_amortissement_id"
                        :options="comptesAmortissement"
                        placeholder="Choisir un compte 28"
                        required
                    />
                    <InputError :message="errors.compte_amortissement_id" />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="compte_dotation_id">Compte de dotation</Label>
                    <NativeSelect
                        id="compte_dotation_id"
                        v-model="dotation"
                        name="compte_dotation_id"
                        :options="comptesDotation"
                        placeholder="Choisir un compte 681"
                        required
                    />
                    <InputError :message="errors.compte_dotation_id" />
                </div>
            </template>
            <p
                v-if="mode === 'degressif'"
                class="text-xs text-muted-foreground sm:col-span-2"
            >
                Dégressif : taux linéaire × 1,5 (3-4 ans), × 2 (5-6 ans) ou ×
                2,5 (plus de 6 ans), à partir du mois de mise en service.
                Coefficients à confirmer pour le Niger.
            </p>
        </fieldset>
    </div>
</template>
