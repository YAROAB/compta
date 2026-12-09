<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option, Organisation } from '@/types';

defineProps<{
    organisation?: Organisation;
    errors: Record<string, string>;
    referentiels: Option[];
    systemes: Option[];
    regimesFiscaux: Option[];
}>();
</script>

<template>
    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-medium text-muted-foreground">
            Identification
        </legend>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="nom">Raison sociale ou nom</Label>
            <Input
                id="nom"
                name="nom"
                :default-value="organisation?.nom"
                required
                autofocus
            />
            <InputError :message="errors.nom" />
        </div>

        <div class="grid gap-2">
            <Label for="sigle">Sigle</Label>
            <Input
                id="sigle"
                name="sigle"
                :default-value="organisation?.sigle ?? ''"
            />
            <InputError :message="errors.sigle" />
        </div>

        <div class="grid gap-2">
            <Label for="forme_juridique">Forme juridique</Label>
            <Input
                id="forme_juridique"
                name="forme_juridique"
                placeholder="SARL, SA, association…"
                :default-value="organisation?.forme_juridique ?? ''"
            />
            <InputError :message="errors.forme_juridique" />
        </div>

        <div class="grid gap-2">
            <Label for="nif">NIF</Label>
            <Input
                id="nif"
                name="nif"
                inputmode="numeric"
                :default-value="organisation?.nif ?? ''"
            />
            <InputError :message="errors.nif" />
        </div>

        <div class="grid gap-2">
            <Label for="rccm">RCCM</Label>
            <Input
                id="rccm"
                name="rccm"
                :default-value="organisation?.rccm ?? ''"
            />
            <InputError :message="errors.rccm" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="adresse">Adresse</Label>
            <Input
                id="adresse"
                name="adresse"
                :default-value="organisation?.adresse ?? ''"
            />
            <InputError :message="errors.adresse" />
        </div>

        <div class="grid gap-2">
            <Label for="ville">Ville</Label>
            <Input
                id="ville"
                name="ville"
                placeholder="Niamey"
                :default-value="organisation?.ville ?? ''"
            />
            <InputError :message="errors.ville" />
        </div>

        <div class="grid gap-2">
            <Label for="telephone">Téléphone</Label>
            <Input
                id="telephone"
                name="telephone"
                type="tel"
                :default-value="organisation?.telephone ?? ''"
            />
            <InputError :message="errors.telephone" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="email">E-mail</Label>
            <Input
                id="email"
                name="email"
                type="email"
                :default-value="organisation?.email ?? ''"
            />
            <InputError :message="errors.email" />
        </div>
    </fieldset>

    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-medium text-muted-foreground">
            Comptabilité et fiscalité
        </legend>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="referentiel">Référentiel comptable</Label>
            <NativeSelect
                id="referentiel"
                name="referentiel"
                :options="referentiels"
                :default-value="organisation?.referentiel ?? 'syscohada'"
                required
            />
            <InputError :message="errors.referentiel" />
        </div>

        <div class="grid gap-2">
            <Label for="systeme">Système comptable</Label>
            <NativeSelect
                id="systeme"
                name="systeme"
                :options="systemes"
                :default-value="organisation?.systeme ?? 'normal'"
                required
            />
            <InputError :message="errors.systeme" />
        </div>

        <div class="grid gap-2">
            <Label for="regime_fiscal">Régime fiscal</Label>
            <NativeSelect
                id="regime_fiscal"
                name="regime_fiscal"
                :options="regimesFiscaux"
                :default-value="organisation?.regime_fiscal"
                placeholder="À préciser plus tard"
            />
            <InputError :message="errors.regime_fiscal" />
        </div>

        <div class="grid gap-2">
            <Label for="devise">Devise</Label>
            <Input
                id="devise"
                name="devise"
                maxlength="3"
                :default-value="organisation?.devise ?? 'XOF'"
            />
            <InputError :message="errors.devise" />
        </div>

        <div class="grid gap-2">
            <Label for="pays">Pays (code ISO)</Label>
            <Input
                id="pays"
                name="pays"
                maxlength="2"
                :default-value="organisation?.pays ?? 'NE'"
            />
            <InputError :message="errors.pays" />
        </div>

        <label class="flex items-center gap-3 sm:col-span-2">
            <input type="hidden" name="assujetti_tva" value="0" />
            <input
                type="checkbox"
                name="assujetti_tva"
                value="1"
                class="size-4 rounded border-input"
                :checked="organisation?.assujetti_tva ?? true"
            />
            <span class="text-sm">Assujetti à la TVA</span>
        </label>
    </fieldset>
</template>
