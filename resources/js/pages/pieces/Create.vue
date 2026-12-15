<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ChevronRight,
    LoaderCircle,
    ScanText,
    TriangleAlert,
} from '@lucide/vue';
import { ref } from 'vue';
import PieceController from '@/actions/App/Http/Controllers/Comptabilite/PieceController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { create, index, show } from '@/routes/ecritures';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Écritures', href: index() },
            { title: 'Saisie depuis une pièce', href: '#' },
        ],
    },
});

defineProps<{
    ocrDisponible: boolean;
    recentes: {
        id: number;
        nom: string;
        date: string | null;
        ecriture: { id: number; libelle: string } | null;
    }[];
}>();

const nomFichier = ref('');
</script>

<template>
    <Head title="Saisie depuis une pièce" />

    <div class="mx-auto grid w-full max-w-2xl gap-6 p-4">
        <Heading
            aide="saisie-piece"
            title="Saisie depuis une pièce"
            description="Déposez une facture : l'application la lit et vous propose l'écriture, à vérifier avant de l'enregistrer."
        />

        <Alert v-if="!ocrDisponible">
            <TriangleAlert />
            <AlertTitle>Lecture des photos indisponible</AlertTitle>
            <AlertDescription>
                L'OCR (Tesseract) n'est pas installé sur le serveur : seuls les
                PDF contenant du texte peuvent être lus.
            </AlertDescription>
        </Alert>

        <Form
            v-bind="PieceController.store.form()"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="fichier">Pièce (PDF ou photo, 10 Mo au plus)</Label>
                <label
                    for="fichier"
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-6 text-center text-sm text-muted-foreground hover:bg-muted/50"
                >
                    <ScanText class="size-8" />
                    <span v-if="nomFichier" class="font-medium text-foreground">
                        {{ nomFichier }}
                    </span>
                    <span v-else>Prendre une photo ou choisir un fichier</span>
                </label>
                <input
                    id="fichier"
                    name="fichier"
                    type="file"
                    accept="application/pdf,image/jpeg,image/png,image/webp"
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
                :disabled="processing || !nomFichier"
            >
                <LoaderCircle v-if="processing" class="animate-spin" />
                {{ processing ? 'Lecture en cours…' : 'Lire la pièce' }}
            </Button>
        </Form>

        <section v-if="recentes.length" class="grid gap-2">
            <h2 class="text-sm font-medium">Pièces récentes</h2>
            <ul class="divide-y rounded-xl border text-sm">
                <li
                    v-for="p in recentes"
                    :key="p.id"
                    class="flex items-center justify-between gap-2 p-3"
                >
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ p.nom }}</p>
                        <p class="text-muted-foreground">
                            {{ p.date ? formatDate(p.date) : '' }}
                        </p>
                    </div>
                    <Link
                        v-if="p.ecriture"
                        :href="show(p.ecriture.id)"
                        class="flex shrink-0 items-center gap-1 underline"
                    >
                        {{ p.ecriture.libelle }}<ChevronRight class="size-4" />
                    </Link>
                    <Link
                        v-else
                        :href="create({ query: { piece: p.id } })"
                        class="shrink-0 text-amber-700 underline dark:text-amber-400"
                    >
                        À saisir
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
