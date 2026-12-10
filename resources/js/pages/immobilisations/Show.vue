<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { LogOut, Pencil, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ImmobilisationController from '@/actions/App/Http/Controllers/Comptabilite/ImmobilisationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { aujourdhui, formatDate, formatMontant } from '@/lib/format';
import { show as ecriture } from '@/routes/ecritures';
import { edit, index } from '@/routes/immobilisations';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Immobilisations', href: index() },
            { title: 'Fiche', href: '#' },
        ],
    },
});

const props = defineProps<{
    immobilisation: {
        id: number;
        code: string;
        libelle: string;
        localisation: string | null;
        compte: string;
        compte_amortissement: string | null;
        compte_dotation: string | null;
        mode: string;
        duree: number | null;
        taux: number | null;
        date_acquisition: string;
        date_mise_en_service: string;
        valeur_origine: number;
        valeur_residuelle: number;
        cumul_aujourdhui: number;
        sortie: {
            date: string;
            motif: string | null;
            prix: number | null;
            ecriture_id: number;
            ecriture: string | null;
            statut: string;
        } | null;
    };
    plan: {
        debut: string;
        fin: string;
        dotation: number;
        cumul: number;
        vnc: number;
    }[];
    dotations: {
        id: number;
        exercice: string;
        montant: number;
        ecriture_id: number;
        ecriture: string | null;
        statut: string;
    }[];
    motifs: Option[];
    modifiable: boolean;
    peutSaisir: boolean;
}>();

const sortieOuverte = ref(false);
const form = useForm({
    date_sortie: aujourdhui(),
    motif: 'cession',
    prix: '',
});

function sortir() {
    form.post(ImmobilisationController.sortir(props.immobilisation.id).url, {
        preserveScroll: true,
    });
}

function supprimer() {
    router.delete(
        ImmobilisationController.destroy(props.immobilisation.id).url,
    );
}
</script>

<template>
    <Head :title="immobilisation.code" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                :title="immobilisation.libelle"
                :description="`${immobilisation.code} · ${immobilisation.compte}`"
            />
            <div v-if="peutSaisir" class="flex shrink-0 gap-2">
                <Button as-child size="sm" variant="outline">
                    <Link :href="edit(immobilisation.id)">
                        <Pencil /><span class="sr-only sm:not-sr-only">
                            Modifier
                        </span>
                    </Link>
                </Button>
                <Button
                    v-if="modifiable"
                    size="sm"
                    variant="outline"
                    aria-label="Retirer du registre"
                    @click="supprimer"
                >
                    <Trash2 />
                </Button>
            </div>
        </div>

        <div
            v-if="immobilisation.sortie"
            class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950"
        >
            Sorti le {{ formatDate(immobilisation.sortie.date) }} ({{
                immobilisation.sortie.motif
            }}<template v-if="immobilisation.sortie.prix !== null">
                , prix {{ formatMontant(immobilisation.sortie.prix) }}</template
            >) ·
            <Link
                :href="ecriture(immobilisation.sortie.ecriture_id)"
                class="underline underline-offset-4"
            >
                {{ immobilisation.sortie.ecriture ?? 'écriture au brouillard' }}
            </Link>
        </div>

        <dl
            class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border p-3 text-sm"
        >
            <div>
                <dt class="text-muted-foreground">Valeur d'origine</dt>
                <dd class="font-semibold tabular-nums">
                    {{ formatMontant(immobilisation.valeur_origine) }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Amortissements à ce jour</dt>
                <dd class="font-semibold tabular-nums">
                    {{ formatMontant(immobilisation.cumul_aujourdhui) }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Mode</dt>
                <dd>
                    {{ immobilisation.mode }}
                    <template v-if="immobilisation.duree">
                        · {{ immobilisation.duree }} ans
                    </template>
                    <template v-if="immobilisation.taux">
                        · {{ immobilisation.taux }} %
                    </template>
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Mise en service</dt>
                <dd>{{ formatDate(immobilisation.date_mise_en_service) }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Acquisition</dt>
                <dd>{{ formatDate(immobilisation.date_acquisition) }}</dd>
            </div>
            <div v-if="immobilisation.valeur_residuelle > 0">
                <dt class="text-muted-foreground">Valeur résiduelle</dt>
                <dd class="tabular-nums">
                    {{ formatMontant(immobilisation.valeur_residuelle) }}
                </dd>
            </div>
            <div v-if="immobilisation.localisation">
                <dt class="text-muted-foreground">Localisation</dt>
                <dd>{{ immobilisation.localisation }}</dd>
            </div>
            <div v-if="immobilisation.compte_amortissement" class="col-span-2">
                <dt class="text-muted-foreground">Comptes</dt>
                <dd>
                    {{ immobilisation.compte_amortissement }} ·
                    {{ immobilisation.compte_dotation }}
                </dd>
            </div>
        </dl>

        <section v-if="plan.length" class="grid gap-2">
            <h2 class="font-medium">Plan d'amortissement</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th class="p-2 text-left font-medium">Période</th>
                            <th class="p-2 text-right font-medium">Dotation</th>
                            <th class="p-2 text-right font-medium">Cumul</th>
                            <th class="p-2 text-right font-medium">VNC</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="a in plan" :key="a.debut">
                            <td class="p-2 text-xs whitespace-nowrap">
                                {{ formatDate(a.debut) }}<br />
                                <span class="text-muted-foreground">au</span>
                                {{ formatDate(a.fin) }}
                            </td>
                            <td class="p-2 text-right">
                                {{ formatMontant(a.dotation) }}
                            </td>
                            <td class="p-2 text-right">
                                {{ formatMontant(a.cumul) }}
                            </td>
                            <td class="p-2 text-right">
                                {{ formatMontant(a.vnc) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <p v-else class="text-sm text-muted-foreground">
            Bien non amortissable : aucune dotation.
        </p>

        <section v-if="dotations.length" class="grid gap-2">
            <h2 class="font-medium">Dotations comptabilisées</h2>
            <ul class="divide-y rounded-xl border text-sm">
                <li
                    v-for="d in dotations"
                    :key="d.id"
                    class="flex items-center justify-between gap-2 p-3"
                >
                    <span>
                        {{ d.exercice }} ·
                        <Link
                            :href="ecriture(d.ecriture_id)"
                            class="underline underline-offset-4"
                        >
                            {{ d.ecriture ?? 'Brouillard' }}
                        </Link>
                        <Badge
                            v-if="d.statut === 'brouillard'"
                            variant="secondary"
                            class="ml-1"
                        >
                            Brouillard
                        </Badge>
                    </span>
                    <span class="tabular-nums">
                        {{ formatMontant(d.montant) }}
                    </span>
                </li>
            </ul>
        </section>

        <section
            v-if="peutSaisir && !immobilisation.sortie"
            class="grid gap-3 rounded-xl border p-3"
        >
            <Button
                v-if="!sortieOuverte"
                variant="outline"
                class="w-full sm:w-auto sm:justify-self-start"
                @click="sortieOuverte = true"
            >
                <LogOut />Enregistrer une sortie (cession, rebut)
            </Button>
            <form v-else class="grid gap-3" @submit.prevent="sortir">
                <h2 class="font-medium">Sortie du patrimoine</h2>
                <p class="text-xs text-muted-foreground">
                    Crée au brouillard la dotation complémentaire, la sortie du
                    bien (81) et, en cas de cession, le prix (485 / 82).
                </p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="date_sortie">Date</Label>
                        <Input
                            id="date_sortie"
                            v-model="form.date_sortie"
                            type="date"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="motif">Motif</Label>
                        <NativeSelect
                            id="motif"
                            v-model="form.motif"
                            :options="motifs"
                        />
                    </div>
                    <div v-if="form.motif === 'cession'" class="grid gap-2">
                        <Label for="prix">Prix de cession</Label>
                        <Input
                            id="prix"
                            v-model="form.prix"
                            inputmode="decimal"
                            placeholder="0"
                        />
                    </div>
                </div>
                <InputError
                    :message="
                        form.errors.date_sortie ??
                        form.errors.motif ??
                        form.errors.prix ??
                        (form.errors as Record<string, string>).sortie
                    "
                />
                <div class="flex gap-2">
                    <Button type="submit" :disabled="form.processing">
                        Créer l'écriture de sortie
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="sortieOuverte = false"
                    >
                        Annuler
                    </Button>
                </div>
            </form>
        </section>
    </div>
</template>
