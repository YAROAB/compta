<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CircleCheck, CircleX, LoaderCircle, TriangleAlert } from '@lucide/vue';
import ImportController from '@/actions/App/Http/Controllers/Comptabilite/ImportController';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/imports';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Import Excel', href: index() },
            { title: 'Aperçu', href: '#' },
        ],
    },
});

type Message = { ligne: number | null; message: string };

defineProps<{
    jeton: string;
    type: { value: string; label: string };
    fichier: string;
    exercice: string | null;
    lignes: number;
    colonnesReconnues: string[];
    colonnesIgnorees: string[];
    analyse: {
        erreurs: Message[];
        nombreErreurs: number;
        avertissements: Message[];
        nombreAvertissements: number;
        colonnes: { cle: string; libelle: string }[];
        apercu: Record<string, string | number | null>[];
        resume: { libelle: string; valeur: string }[];
        peutImporter: boolean;
    };
}>();
</script>

<template>
    <Head :title="`Aperçu : ${type.label}`" />

    <div class="mx-auto grid w-full max-w-4xl gap-6 p-4">
        <Heading
            :title="`Aperçu : ${type.label}`"
            :description="`${fichier} · ${lignes} ligne(s)${exercice ? ` · exercice ${exercice}` : ''}`"
        />

        <Alert v-if="analyse.peutImporter">
            <CircleCheck />
            <AlertTitle>Fichier prêt à importer</AlertTitle>
            <AlertDescription>
                Vérifiez l'aperçu, puis lancez l'import.
            </AlertDescription>
        </Alert>
        <Alert v-else variant="destructive">
            <CircleX />
            <AlertTitle>
                {{
                    analyse.nombreErreurs
                        ? `${analyse.nombreErreurs} erreur(s) à corriger`
                        : 'Rien à importer'
                }}
            </AlertTitle>
            <AlertDescription>
                Corrigez le fichier puis déposez-le à nouveau. Rien n'a été
                enregistré.
            </AlertDescription>
        </Alert>

        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div
                v-for="r in analyse.resume"
                :key="r.libelle"
                class="rounded-xl border p-3"
            >
                <dt class="text-xs text-muted-foreground">{{ r.libelle }}</dt>
                <dd class="font-semibold tabular-nums">{{ r.valeur }}</dd>
            </div>
        </dl>

        <section class="grid gap-1 text-sm">
            <p>
                <span class="font-medium">Colonnes reconnues :</span>
                {{ colonnesReconnues.join(', ') || 'aucune' }}
            </p>
            <p v-if="colonnesIgnorees.length" class="text-muted-foreground">
                <span class="font-medium">Ignorées :</span>
                {{ colonnesIgnorees.join(', ') }}
            </p>
        </section>

        <section v-if="analyse.erreurs.length" class="grid gap-2">
            <h2 class="text-sm font-medium text-destructive">Erreurs</h2>
            <ul
                class="divide-y rounded-xl border border-destructive/40 text-sm"
            >
                <li
                    v-for="(e, i) in analyse.erreurs"
                    :key="i"
                    class="flex gap-3 p-2"
                >
                    <span class="w-16 shrink-0 text-muted-foreground">
                        {{ e.ligne ? `Ligne ${e.ligne}` : 'Fichier' }}
                    </span>
                    <span>{{ e.message }}</span>
                </li>
            </ul>
            <p
                v-if="analyse.nombreErreurs > analyse.erreurs.length"
                class="text-xs text-muted-foreground"
            >
                … et {{ analyse.nombreErreurs - analyse.erreurs.length }}
                autre(s).
            </p>
        </section>

        <section v-if="analyse.avertissements.length" class="grid gap-2">
            <h2
                class="flex items-center gap-1 text-sm font-medium text-amber-700 dark:text-amber-400"
            >
                <TriangleAlert class="size-4" />Avertissements
            </h2>
            <ul class="divide-y rounded-xl border text-sm">
                <li
                    v-for="(a, i) in analyse.avertissements"
                    :key="i"
                    class="flex gap-3 p-2"
                >
                    <span class="w-16 shrink-0 text-muted-foreground">
                        {{ a.ligne ? `Ligne ${a.ligne}` : 'Fichier' }}
                    </span>
                    <span>{{ a.message }}</span>
                </li>
            </ul>
            <p
                v-if="
                    analyse.nombreAvertissements > analyse.avertissements.length
                "
                class="text-xs text-muted-foreground"
            >
                … et
                {{
                    analyse.nombreAvertissements - analyse.avertissements.length
                }}
                autre(s).
            </p>
        </section>

        <section v-if="analyse.apercu.length" class="grid gap-2">
            <h2 class="text-sm font-medium">
                Aperçu ({{ analyse.apercu.length }} premières lignes)
            </h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs">
                        <tr>
                            <th class="p-2">Ligne</th>
                            <th
                                v-for="c in analyse.colonnes"
                                :key="c.cle"
                                class="p-2 whitespace-nowrap"
                            >
                                {{ c.libelle }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="(l, i) in analyse.apercu" :key="i">
                            <td class="p-2 text-muted-foreground">
                                {{ l.ligne }}
                            </td>
                            <td
                                v-for="c in analyse.colonnes"
                                :key="c.cle"
                                class="p-2 whitespace-nowrap tabular-nums"
                            >
                                {{ l[c.cle] }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Link
                :href="ImportController.destroy(jeton)"
                method="delete"
                as="button"
                class="rounded-md border px-4 py-2 text-sm"
            >
                Abandonner
            </Link>
            <Form
                v-if="analyse.peutImporter"
                v-bind="ImportController.importer.form(jeton)"
                v-slot="{ processing, errors }"
            >
                <p v-if="errors.import" class="mb-2 text-sm text-destructive">
                    {{ errors.import }}
                </p>
                <Button type="submit" class="w-full" :disabled="processing">
                    <LoaderCircle v-if="processing" class="animate-spin" />
                    Importer
                </Button>
            </Form>
        </div>
    </div>
</template>
