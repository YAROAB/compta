<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Projet } from '@/types';

defineProps<{
    projet?: Projet;
    errors: Record<string, string>;
    comptesTresorerie: { value: string; label: string }[];
}>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="code">Code</Label>
            <Input
                id="code"
                name="code"
                :default-value="projet?.code"
                placeholder="Ex. PASEC-2027"
                maxlength="20"
                required
                autofocus
            />
            <InputError :message="errors.code" />
        </div>
        <div class="grid gap-2">
            <Label for="bailleur">Bailleur de fonds</Label>
            <Input
                id="bailleur"
                name="bailleur"
                :default-value="projet?.bailleur ?? ''"
                placeholder="Ex. Union européenne, AFD, État"
            />
            <InputError :message="errors.bailleur" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="intitule">Intitulé du projet</Label>
            <Input
                id="intitule"
                name="intitule"
                :default-value="projet?.intitule"
                required
            />
            <InputError :message="errors.intitule" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="convention">Convention de financement</Label>
            <Input
                id="convention"
                name="convention"
                :default-value="projet?.convention ?? ''"
                placeholder="Référence de la convention"
            />
            <InputError :message="errors.convention" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="compte_tresorerie_id">Compte bancaire du projet</Label>
            <NativeSelect
                id="compte_tresorerie_id"
                name="compte_tresorerie_id"
                :options="comptesTresorerie"
                placeholder="Aucun (facultatif)"
                :default-value="
                    projet?.compte_tresorerie_id
                        ? String(projet.compte_tresorerie_id)
                        : ''
                "
            />
            <InputError :message="errors.compte_tresorerie_id" />
        </div>
        <div
            class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-4 sm:col-span-2"
        >
            <div class="grid gap-2">
                <Label for="date_debut">Début</Label>
                <Input
                    id="date_debut"
                    name="date_debut"
                    type="date"
                    class="min-w-0"
                    :default-value="projet?.date_debut"
                    required
                />
                <InputError :message="errors.date_debut" />
            </div>
            <div class="grid gap-2">
                <Label for="date_fin">Fin</Label>
                <Input
                    id="date_fin"
                    name="date_fin"
                    type="date"
                    class="min-w-0"
                    :default-value="projet?.date_fin"
                    required
                />
                <InputError :message="errors.date_fin" />
            </div>
        </div>
        <label v-if="projet" class="flex items-center gap-2 text-sm">
            <input type="hidden" name="actif" value="0" />
            <input
                type="checkbox"
                name="actif"
                value="1"
                class="size-4"
                :checked="projet.actif"
            />
            Projet actif (ouvert à l'imputation)
        </label>
    </div>
</template>
