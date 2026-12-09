<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from '@/types';

/**
 * Champs nom et calendrier d'un modèle d'écriture, à placer dans un <Form>.
 */
const props = defineProps<{
    periodicites: Option[];
    errors: Record<string, string | undefined>;
    valeurs?: {
        nom: string;
        periodicite: string | null;
        prochaine_echeance: string | null;
        date_fin: string | null;
        actif: boolean;
    };
    avecActif?: boolean;
}>();

const periodicite = ref(props.valeurs?.periodicite ?? 'mensuelle');
const actif = ref(props.valeurs?.actif ?? true);
const optionsPeriodicite: Option[] = [
    { value: '', label: 'Pas de répétition (modèle seul)' },
    ...props.periodicites,
];
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-2">
            <Label for="nom">Nom du modèle</Label>
            <Input
                id="nom"
                name="nom"
                required
                maxlength="100"
                placeholder="Loyer du bureau"
                :default-value="valeurs?.nom"
            />
            <InputError :message="errors.nom" />
        </div>

        <div class="grid gap-2">
            <Label for="periodicite">Répétition</Label>
            <NativeSelect
                id="periodicite"
                v-model="periodicite"
                name="periodicite"
                :options="optionsPeriodicite"
            />
            <InputError :message="errors.periodicite" />
        </div>

        <div v-if="periodicite" class="grid grid-cols-2 gap-3">
            <div class="grid gap-2">
                <Label for="prochaine_echeance">Prochaine échéance</Label>
                <Input
                    id="prochaine_echeance"
                    name="prochaine_echeance"
                    type="date"
                    required
                    :default-value="valeurs?.prochaine_echeance ?? undefined"
                />
                <InputError :message="errors.prochaine_echeance" />
            </div>
            <div class="grid gap-2">
                <Label for="date_fin">Fin (facultatif)</Label>
                <Input
                    id="date_fin"
                    name="date_fin"
                    type="date"
                    :default-value="valeurs?.date_fin ?? undefined"
                />
                <InputError :message="errors.date_fin" />
            </div>
            <p class="col-span-2 text-xs text-muted-foreground">
                Chaque échéance est créée au brouillard : vous la vérifiez puis
                la validez. Un jour 29, 30 ou 31 suit la fin des mois courts.
            </p>
        </div>

        <label v-if="avecActif" class="flex items-center gap-2 text-sm">
            <Checkbox
                :model-value="actif"
                @update:model-value="(v) => (actif = v === true)"
            />
            Abonnement actif
            <input type="hidden" name="actif" :value="actif ? '1' : '0'" />
        </label>
    </div>
</template>
