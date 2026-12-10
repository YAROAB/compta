<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Camera, LoaderCircle, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import DepotController from '@/actions/App/Http/Controllers/Comptabilite/DepotController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { fichier, index } from '@/routes/depot';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mes pièces', href: index() }],
    },
});

type Piece = {
    id: number;
    nom: string;
    commentaire: string | null;
    date: string | null;
    deposant: string | null;
    statut: 'recue' | 'comptabilisee' | 'ecartee';
    motif_ecart: string | null;
};

defineProps<{ pieces: Piece[] }>();

const noms = ref<string[]>([]);
const resume = computed(() =>
    noms.value.length > 1
        ? `${noms.value.length} pièces choisies`
        : (noms.value[0] ?? ''),
);

const statuts: Record<
    Piece['statut'],
    { label: string; variant: 'secondary' | 'default' | 'destructive' }
> = {
    recue: { label: 'Reçue', variant: 'secondary' },
    comptabilisee: { label: 'Comptabilisée', variant: 'default' },
    ecartee: { label: 'Écartée', variant: 'destructive' },
};

function erreurFichiers(errors: Record<string, string>): string | undefined {
    return (
        errors.fichiers ??
        Object.entries(errors).find(([cle]) => cle.startsWith('fichiers.'))?.[1]
    );
}
</script>

<template>
    <Head title="Mes pièces" />

    <div class="mx-auto grid w-full max-w-2xl gap-6 p-4">
        <Heading
            aide="depot"
            title="Envoyer mes pièces"
            description="Photographiez vos factures, reçus et relevés : votre comptable les reçoit et les enregistre."
        />

        <Form
            v-bind="DepotController.store.form()"
            class="grid gap-4"
            reset-on-success
            @success="noms = []"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <label
                    for="fichiers"
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground hover:bg-muted/50"
                >
                    <Camera class="size-8" />
                    <span v-if="resume" class="font-medium text-foreground">
                        {{ resume }}
                    </span>
                    <span v-else>
                        Prendre une photo ou choisir des fichiers (PDF ou photo,
                        10 Mo au plus chacun)
                    </span>
                </label>
                <input
                    id="fichiers"
                    name="fichiers[]"
                    type="file"
                    multiple
                    accept="application/pdf,image/jpeg,image/png,image/webp"
                    class="sr-only"
                    @change="
                        noms = Array.from(
                            ($event.target as HTMLInputElement).files ?? [],
                        ).map((f) => f.name)
                    "
                />
                <InputError :message="erreurFichiers(errors)" />
            </div>
            <div class="grid gap-2">
                <Label for="commentaire"
                    >Note pour le comptable (facultatif)</Label
                >
                <Input
                    id="commentaire"
                    name="commentaire"
                    maxlength="500"
                    placeholder="Ex. : carburant du mois, payé en espèces"
                />
                <InputError :message="errors.commentaire" />
            </div>
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing || !noms.length"
            >
                <LoaderCircle v-if="processing" class="animate-spin" />
                <Send v-else />
                {{ processing ? 'Envoi en cours…' : 'Envoyer au cabinet' }}
            </Button>
        </Form>

        <section class="grid gap-2">
            <h2 class="text-sm font-medium">Pièces envoyées</h2>
            <p v-if="!pieces.length" class="text-sm text-muted-foreground">
                Aucune pièce envoyée pour l'instant.
            </p>
            <ul v-else class="divide-y rounded-xl border text-sm">
                <li v-for="p in pieces" :key="p.id" class="grid gap-1 p-3">
                    <div class="flex items-center justify-between gap-2">
                        <a
                            :href="fichier(p.id).url"
                            target="_blank"
                            class="min-w-0 truncate font-medium underline"
                        >
                            {{ p.nom }}
                        </a>
                        <Badge :variant="statuts[p.statut].variant">
                            {{ statuts[p.statut].label }}
                        </Badge>
                    </div>
                    <p class="text-muted-foreground">
                        {{ p.date ? formatDate(p.date) : '' }}
                        <template v-if="p.deposant">
                            · {{ p.deposant }}</template
                        >
                    </p>
                    <p v-if="p.commentaire" class="text-muted-foreground">
                        {{ p.commentaire }}
                    </p>
                    <p
                        v-if="p.statut === 'ecartee' && p.motif_ecart"
                        class="text-destructive"
                    >
                        Motif : {{ p.motif_ecart }}
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
