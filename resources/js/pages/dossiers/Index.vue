<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarClock,
    CheckCircle2,
    CircleAlert,
    Landmark,
    NotebookPen,
    Receipt,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { index } from '@/routes/dossiers';
import { switchMethod } from '@/routes/organisations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dossiers', href: index() }],
    },
});

type Niveau = 'retard' | 'attention' | 'a_jour';

type Dossier = {
    id: number;
    nom: string;
    sigle: string | null;
    referentiel: string;
    role: string;
    niveau: Niveau;
    alertes: { type: string; niveau: Niveau; message: string }[];
    brouillard: { nombre: number; plus_ancien: string | null };
    derniere_saisie: string | null;
    exercice: { libelle: string; date_fin: string } | null;
    tva: { mois: string; echeance: string; statut: string } | null;
    rapprochement: { dernier_releve: string; non_rapprochees: number } | null;
    echeances: {
        type: string;
        libelle: string;
        date: string;
        jours: number;
        niveau: Niveau;
    }[];
};

const props = defineProps<{
    dossiers: Dossier[];
    synthese: {
        total: number;
        retard: number;
        attention: number;
        brouillard: number;
        non_rapprochees: number;
    };
    courante: number | null;
}>();

const filtre = ref<Niveau | 'tous'>('tous');
const recherche = ref('');

const filtres = computed(() => [
    { valeur: 'tous' as const, libelle: 'Tous', nombre: props.synthese.total },
    {
        valeur: 'retard' as const,
        libelle: 'En retard',
        nombre: props.synthese.retard,
    },
    {
        valeur: 'attention' as const,
        libelle: 'À surveiller',
        nombre: props.synthese.attention,
    },
    {
        valeur: 'a_jour' as const,
        libelle: 'À jour',
        nombre:
            props.synthese.total -
            props.synthese.retard -
            props.synthese.attention,
    },
]);

const visibles = computed(() => {
    const terme = recherche.value.trim().toLowerCase();

    return props.dossiers.filter(
        (d) =>
            (filtre.value === 'tous' || d.niveau === filtre.value) &&
            (terme === '' ||
                d.nom.toLowerCase().includes(terme) ||
                (d.sigle ?? '').toLowerCase().includes(terme)),
    );
});

const echeances = computed(() =>
    props.dossiers
        .flatMap((d) => d.echeances.map((e) => ({ ...e, dossier: d })))
        .sort((a, b) => a.date.localeCompare(b.date))
        .slice(0, 8),
);

const libelleNiveau: Record<Niveau, string> = {
    retard: 'En retard',
    attention: 'À surveiller',
    a_jour: 'À jour',
};

const couleurNiveau: Record<Niveau, string> = {
    retard: 'text-red-700 dark:text-red-300',
    attention: 'text-amber-700 dark:text-amber-300',
    a_jour: 'text-emerald-700 dark:text-emerald-300',
};

const libelleTva: Record<string, string> = {
    liquidee: 'liquidée',
    brouillard: 'au brouillard',
    a_faire: 'à liquider',
};

function delai(jours: number): string {
    if (jours === 0) {
        return "aujourd'hui";
    }

    return jours > 0 ? `dans ${jours} j` : `dépassée de ${Math.abs(jours)} j`;
}

function ouvrir(id: number) {
    router.visit(switchMethod(id));
}
</script>

<template>
    <Head title="Dossiers" />

    <div class="mx-auto grid w-full max-w-5xl gap-6 p-4">
        <Heading
            aide="dossiers"
            title="Dossiers"
            description="Vue d'ensemble de vos organisations : retards, brouillards, échéances et rapprochements."
        />

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border p-3">
                <p class="text-2xl font-semibold">{{ synthese.total }}</p>
                <p class="text-sm text-muted-foreground">Dossiers</p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-2xl font-semibold" :class="couleurNiveau.retard">
                    {{ synthese.retard }}
                </p>
                <p class="text-sm text-muted-foreground">En retard</p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-2xl font-semibold">{{ synthese.brouillard }}</p>
                <p class="text-sm text-muted-foreground">
                    Écritures au brouillard
                </p>
            </div>
            <div class="rounded-xl border p-3">
                <p class="text-2xl font-semibold">
                    {{ synthese.non_rapprochees }}
                </p>
                <p class="text-sm text-muted-foreground">
                    Lignes de relevé à rapprocher
                </p>
            </div>
        </section>

        <section v-if="echeances.length" class="rounded-xl border p-4">
            <h2 class="mb-3 flex items-center gap-2 font-medium">
                <CalendarClock class="size-4 text-muted-foreground" />
                Prochaines échéances
            </h2>
            <ul class="grid gap-2 text-sm">
                <li
                    v-for="(e, i) in echeances"
                    :key="i"
                    class="flex flex-wrap items-baseline justify-between gap-x-3"
                >
                    <span class="min-w-0">
                        <span class="font-medium">{{
                            e.dossier.sigle ?? e.dossier.nom
                        }}</span>
                        · {{ e.libelle }}
                    </span>
                    <span :class="couleurNiveau[e.niveau]">
                        {{ formatDate(e.date) }} ({{ delai(e.jours) }})
                    </span>
                </li>
            </ul>
            <p class="mt-3 text-xs text-muted-foreground">
                Échéances indicatives, à confirmer avec votre expert-comptable.
            </p>
        </section>

        <div class="grid gap-3">
            <Input
                v-model="recherche"
                type="search"
                placeholder="Rechercher un dossier"
                aria-label="Rechercher un dossier"
            />
            <div class="flex gap-2 overflow-x-auto pb-1">
                <Button
                    v-for="f in filtres"
                    :key="f.valeur"
                    size="sm"
                    :variant="filtre === f.valeur ? 'default' : 'outline'"
                    @click="filtre = f.valeur"
                >
                    {{ f.libelle }} ({{ f.nombre }})
                </Button>
            </div>
        </div>

        <p
            v-if="visibles.length === 0"
            class="rounded-xl border p-4 text-sm text-muted-foreground"
        >
            Aucun dossier ne correspond.
        </p>

        <ul class="grid gap-3">
            <li
                v-for="d in visibles"
                :key="d.id"
                class="grid gap-3 rounded-xl border p-4"
            >
                <div class="flex items-start gap-3">
                    <component
                        :is="
                            d.niveau === 'retard'
                                ? CircleAlert
                                : d.niveau === 'attention'
                                  ? AlertTriangle
                                  : CheckCircle2
                        "
                        class="mt-0.5 size-5 shrink-0"
                        :class="couleurNiveau[d.niveau]"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ d.nom }}
                            <span v-if="d.sigle" class="text-muted-foreground">
                                ({{ d.sigle }})
                            </span>
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ d.referentiel }} · {{ d.role }}
                        </p>
                    </div>
                    <Badge v-if="d.id === courante" variant="secondary">
                        Active
                    </Badge>
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="ouvrir(d.id)"
                    >
                        Ouvrir
                    </Button>
                </div>

                <ul v-if="d.alertes.length" class="grid gap-1 text-sm">
                    <li
                        v-for="(a, i) in d.alertes"
                        :key="i"
                        :class="couleurNiveau[a.niveau]"
                    >
                        {{ a.message }}
                    </li>
                </ul>
                <p v-else class="text-sm" :class="couleurNiveau.a_jour">
                    {{ libelleNiveau.a_jour }}
                </p>

                <dl
                    class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4"
                >
                    <div>
                        <dt
                            class="flex items-center gap-1 text-muted-foreground"
                        >
                            <NotebookPen class="size-3.5" />Dernière saisie
                        </dt>
                        <dd>
                            {{
                                d.derniere_saisie
                                    ? formatDate(d.derniere_saisie)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Brouillard</dt>
                        <dd>{{ d.brouillard.nombre }}</dd>
                    </div>
                    <div>
                        <dt
                            class="flex items-center gap-1 text-muted-foreground"
                        >
                            <Receipt class="size-3.5" />TVA
                        </dt>
                        <dd>
                            {{
                                d.tva
                                    ? `${d.tva.mois} ${libelleTva[d.tva.statut]}`
                                    : 'Non assujetti'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="flex items-center gap-1 text-muted-foreground"
                        >
                            <Landmark class="size-3.5" />Rapprochement
                        </dt>
                        <dd>
                            {{
                                d.rapprochement
                                    ? `Relevé au ${formatDate(d.rapprochement.dernier_releve)}`
                                    : 'Aucun relevé'
                            }}
                        </dd>
                    </div>
                </dl>
            </li>
        </ul>
    </div>
</template>
