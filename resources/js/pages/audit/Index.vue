<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ChevronDown,
    Download,
    ExternalLink,
    Search,
    ShieldAlert,
    ShieldCheck,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { formatDateHeure } from '@/lib/format';
import { exportMethod, index } from '@/routes/audit';
import type { Option, Pagine } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Piste d'audit", href: index() }],
    },
});

type Trace = {
    id: number;
    le: string;
    utilisateur: string | null;
    action: string;
    action_label: string;
    famille: string;
    description: string;
    details: Record<string, unknown> | null;
    ip: string | null;
    lien: string | null;
};

type Filtres = {
    famille: string | null;
    utilisateur: number | null;
    du: string | null;
    au: string | null;
    q: string;
};

const props = defineProps<{
    traces: Pagine<Trace>;
    familles: Option[];
    utilisateurs: Option[];
    filtres: Filtres;
    integrite: {
        intacte: boolean;
        lignes: number;
        premiere_anomalie: number | null;
    };
}>();

const recherche = ref(props.filtres.q);
const { appliquer, appliquerPlusTard } = useFiltres(index().url);

watch(recherche, (q) => appliquerPlusTard({ ...props.filtres, q }));

function filtrer(champ: keyof Filtres, valeur: string | null) {
    appliquer({ ...props.filtres, q: recherche.value, [champ]: valeur });
}

const ouverte = ref<number | null>(null);

const couleurs: Record<string, string> = {
    ecritures: 'border-sky-300 text-sky-800 dark:text-sky-300',
    imports: 'border-violet-300 text-violet-800 dark:text-violet-300',
    pointage: 'border-emerald-300 text-emerald-800 dark:text-emerald-300',
    exercices: 'border-amber-300 text-amber-800 dark:text-amber-300',
    parametrage: 'border-slate-300 text-slate-700 dark:text-slate-300',
};

function urlExport(): string {
    const query = Object.fromEntries(
        Object.entries({ ...props.filtres, q: recherche.value }).filter(
            ([, v]) => v !== null && v !== '',
        ),
    ) as Record<string, string>;

    return exportMethod({ query }).url;
}
</script>

<template>
    <Head title="Piste d'audit" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="audit"
                title="Piste d'audit"
                description="Qui a saisi, validé, modifié, contre-passé ou importé quoi, et quand. Rien ne s'y modifie ni ne s'y supprime."
            />
            <Button as-child size="sm" variant="outline" class="shrink-0">
                <a :href="urlExport()"><Download />CSV</a>
            </Button>
        </div>

        <p
            v-if="integrite.intacte"
            class="flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200"
        >
            <ShieldCheck class="size-4 shrink-0" />
            Chaîne intacte : {{ integrite.lignes }} opération(s) vérifiée(s).
        </p>
        <p
            v-else
            class="flex items-center gap-2 rounded-xl border border-destructive bg-destructive/10 p-3 text-sm text-destructive"
        >
            <ShieldAlert class="size-4 shrink-0" />
            Anomalie détectée à l'opération n° {{ integrite.premiere_anomalie }}
            : la piste a été altérée hors de l'application.
        </p>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <NativeSelect
                aria-label="Type d'action"
                :model-value="filtres.famille ?? ''"
                :options="familles"
                placeholder="Toutes les actions"
                @update:model-value="(v) => filtrer('famille', v)"
            />
            <NativeSelect
                aria-label="Utilisateur"
                :model-value="
                    filtres.utilisateur ? String(filtres.utilisateur) : ''
                "
                :options="utilisateurs"
                placeholder="Tous les utilisateurs"
                @update:model-value="(v) => filtrer('utilisateur', v)"
            />
            <Input
                type="date"
                aria-label="Du"
                :model-value="filtres.du ?? ''"
                @change="
                    filtrer('du', ($event.target as HTMLInputElement).value)
                "
            />
            <Input
                type="date"
                aria-label="Au"
                :model-value="filtres.au ?? ''"
                @change="
                    filtrer('au', ($event.target as HTMLInputElement).value)
                "
            />
            <div class="relative col-span-2 sm:col-span-4">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="recherche"
                    type="search"
                    placeholder="Rechercher dans les descriptions"
                    class="pl-9"
                />
            </div>
        </div>

        <p
            v-if="traces.data.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucune opération ne correspond à ces filtres.
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="t in traces.data" :key="t.id" class="p-3">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge
                                variant="outline"
                                :class="couleurs[t.famille]"
                            >
                                {{ t.action_label }}
                            </Badge>
                            <span class="text-xs text-muted-foreground">
                                {{ formatDateHeure(t.le) }}
                            </span>
                        </div>
                        <p class="text-sm break-words">{{ t.description }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ t.utilisateur ?? 'Système' }}
                            <template v-if="t.ip"> · {{ t.ip }}</template>
                            · n° {{ t.id }}
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <Button
                            v-if="t.lien"
                            as-child
                            size="icon"
                            variant="ghost"
                            aria-label="Voir l'écriture"
                        >
                            <Link :href="t.lien"><ExternalLink /></Link>
                        </Button>
                        <Button
                            v-if="t.details"
                            size="icon"
                            variant="ghost"
                            :aria-label="
                                ouverte === t.id
                                    ? 'Masquer le détail'
                                    : 'Voir le détail'
                            "
                            @click="ouverte = ouverte === t.id ? null : t.id"
                        >
                            <ChevronDown
                                :class="
                                    ouverte === t.id
                                        ? 'rotate-180 transition-transform'
                                        : 'transition-transform'
                                "
                            />
                        </Button>
                    </div>
                </div>
                <pre
                    v-if="ouverte === t.id && t.details"
                    class="mt-2 overflow-x-auto rounded-lg bg-muted p-2 text-xs"
                    >{{ JSON.stringify(t.details, null, 2) }}</pre>
            </li>
        </ul>

        <Pagination :page="traces" />
    </div>
</template>
