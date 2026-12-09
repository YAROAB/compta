<script setup lang="ts">
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from '@/types';

export type TiersFormulaire = {
    id?: number;
    type: string;
    code: string;
    nom: string;
    compte_id: number;
    nif: string | null;
    rccm: string | null;
    telephone: string | null;
    email: string | null;
    adresse: string | null;
    ville: string | null;
    actif: boolean;
};

const props = defineProps<{
    tiers?: TiersFormulaire;
    typeInitial?: string;
    errors: Record<string, string>;
    types: Option[];
    comptes: Option[];
    comptesParDefaut: Record<string, number | null>;
}>();

const type = ref(props.tiers?.type ?? props.typeInitial ?? 'client');
const compte = ref(
    String(props.tiers?.compte_id ?? props.comptesParDefaut[type.value] ?? ''),
);

// Nouveau tiers : le compte collectif suit le type choisi.
watch(type, (nouveau) => {
    if (!props.tiers) {
        compte.value = String(props.comptesParDefaut[nouveau] ?? '');
    }
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="type">Type</Label>
            <NativeSelect
                id="type"
                v-model="type"
                name="type"
                :options="types"
                required
            />
            <InputError :message="errors.type" />
        </div>

        <div class="grid gap-2">
            <Label for="code">Code</Label>
            <Input
                id="code"
                name="code"
                class="uppercase placeholder:normal-case"
                :default-value="tiers?.code ?? ''"
                placeholder="Automatique si vide"
            />
            <InputError :message="errors.code" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="nom">Nom ou raison sociale</Label>
            <Input
                id="nom"
                name="nom"
                :default-value="tiers?.nom"
                required
                autofocus
            />
            <InputError :message="errors.nom" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="compte_id">Compte collectif</Label>
            <NativeSelect
                id="compte_id"
                v-model="compte"
                name="compte_id"
                :options="comptes"
                required
            />
            <InputError :message="errors.compte_id" />
        </div>

        <div class="grid gap-2">
            <Label for="telephone">Téléphone</Label>
            <Input
                id="telephone"
                name="telephone"
                type="tel"
                :default-value="tiers?.telephone ?? ''"
            />
            <InputError :message="errors.telephone" />
        </div>

        <div class="grid gap-2">
            <Label for="email">E-mail</Label>
            <Input
                id="email"
                name="email"
                type="email"
                :default-value="tiers?.email ?? ''"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="nif">NIF</Label>
            <Input id="nif" name="nif" :default-value="tiers?.nif ?? ''" />
            <InputError :message="errors.nif" />
        </div>

        <div class="grid gap-2">
            <Label for="rccm">RCCM</Label>
            <Input id="rccm" name="rccm" :default-value="tiers?.rccm ?? ''" />
            <InputError :message="errors.rccm" />
        </div>

        <div class="grid gap-2">
            <Label for="adresse">Adresse</Label>
            <Input
                id="adresse"
                name="adresse"
                :default-value="tiers?.adresse ?? ''"
            />
            <InputError :message="errors.adresse" />
        </div>

        <div class="grid gap-2">
            <Label for="ville">Ville</Label>
            <Input
                id="ville"
                name="ville"
                :default-value="tiers?.ville ?? ''"
            />
            <InputError :message="errors.ville" />
        </div>

        <label
            v-if="tiers"
            class="flex items-center gap-3 text-sm sm:col-span-2"
        >
            <input type="hidden" name="actif" value="0" />
            <input
                type="checkbox"
                name="actif"
                value="1"
                class="size-4"
                :checked="tiers.actif"
            />
            Tiers actif
        </label>
    </div>
</template>
