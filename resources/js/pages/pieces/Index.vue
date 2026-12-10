<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Eye, NotebookPen, Plus, TriangleAlert } from '@lucide/vue';
import PieceDeposeeController from '@/actions/App/Http/Controllers/Comptabilite/PieceDeposeeController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMontant } from '@/lib/format';
import { create as creerEcriture } from '@/routes/ecritures';
import { create, index } from '@/routes/pieces';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pièces à traiter', href: index() }],
    },
});

defineProps<{
    pieces: {
        id: number;
        nom: string;
        commentaire: string | null;
        date: string | null;
        deposant: string | null;
        client: boolean;
        image: boolean;
        lue: boolean;
        ttc: number | null;
        url: string;
    }[];
}>();
</script>

<template>
    <Head title="Pièces à traiter" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="pieces"
                title="Pièces à traiter"
                description="Pièces reçues, notamment depuis l'espace client, pas encore comptabilisées."
            />
            <Button as-child size="sm" variant="outline">
                <Link :href="create()"><Plus />Déposer</Link>
            </Button>
        </div>

        <p v-if="!pieces.length" class="text-sm text-muted-foreground">
            Aucune pièce en attente.
        </p>

        <ul v-else class="divide-y rounded-xl border text-sm">
            <li v-for="p in pieces" :key="p.id" class="grid gap-2 p-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ p.nom }}</p>
                        <p class="text-muted-foreground">
                            {{ p.date ? formatDate(p.date) : '' }}
                            <template v-if="p.deposant">
                                · {{ p.deposant }}</template
                            >
                            <template v-if="p.ttc !== null">
                                · {{ formatMontant(p.ttc) }}</template
                            >
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <Badge v-if="p.client" variant="secondary"
                            >Client</Badge
                        >
                        <Badge v-if="!p.lue" variant="outline">
                            <TriangleAlert />Non lue
                        </Badge>
                    </div>
                </div>
                <p v-if="p.commentaire" class="text-muted-foreground italic">
                    « {{ p.commentaire }} »
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <Button as-child size="sm">
                        <Link :href="creerEcriture({ query: { piece: p.id } })">
                            <NotebookPen />Comptabiliser
                        </Link>
                    </Button>
                    <Button as-child size="sm" variant="outline">
                        <a :href="p.url" target="_blank"><Eye />Voir</a>
                    </Button>
                    <details class="w-full sm:w-auto">
                        <summary
                            class="cursor-pointer text-muted-foreground underline"
                        >
                            Écarter
                        </summary>
                        <Form
                            v-bind="PieceDeposeeController.ecarter.form(p.id)"
                            class="mt-2 flex flex-wrap gap-2"
                            v-slot="{ errors, processing }"
                        >
                            <Input
                                name="motif"
                                maxlength="255"
                                placeholder="Motif (doublon, illisible…)"
                                class="min-w-48 flex-1"
                            />
                            <Button
                                type="submit"
                                size="sm"
                                variant="destructive"
                                :disabled="processing"
                            >
                                Écarter
                            </Button>
                            <InputError
                                :message="errors.motif"
                                class="w-full"
                            />
                        </Form>
                    </details>
                </div>
            </li>
        </ul>
    </div>
</template>
