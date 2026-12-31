<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import AnalytiqueController from '@/actions/App/Http/Controllers/Comptabilite/AnalytiqueController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { balanceAnalytique } from '@/routes';
import { index } from '@/routes/plans-analytiques';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Plans analytiques', href: index() }],
    },
});

type Section = {
    id: number;
    code: string;
    intitule: string;
    actif: boolean;
    utilisee: boolean;
};

type Plan = {
    id: number;
    code: string;
    intitule: string;
    actif: boolean;
    sections: Section[];
};

const props = defineProps<{ plans: Plan[]; peutModifier: boolean }>();

const page = usePage();
const erreurGenerale = computed(
    () => (page.props.errors as Record<string, string>).analytique,
);

/** Découpages les plus courants, pour démarrer en un clic. */
const exemples = [
    { code: 'CC', intitule: 'Centres de coût' },
    { code: 'ACT', intitule: 'Activités' },
    { code: 'AG', intitule: 'Agences' },
];

// Fenêtre ouverte : un plan (nouveau ou modifié) ou une section modifiée.
type Edition =
    | { type: 'plan'; plan: Plan | null; code: string; intitule: string }
    | { type: 'section'; section: Section };

const edition = ref<Edition | null>(null);

function nouveauPlan(exemple?: { code: string; intitule: string }) {
    edition.value = {
        type: 'plan',
        plan: null,
        code: exemple?.code ?? '',
        intitule: exemple?.intitule ?? '',
    };
}

function modifierPlan(plan: Plan) {
    edition.value = {
        type: 'plan',
        plan,
        code: plan.code,
        intitule: plan.intitule,
    };
}

const action = computed(() => {
    const e = edition.value;

    if (!e) {
        return null;
    }

    if (e.type === 'section') {
        return AnalytiqueController.updateSection.form(e.section.id);
    }

    return e.plan
        ? AnalytiqueController.updatePlan.form(e.plan.id)
        : AnalytiqueController.storePlan.form();
});

const valeurs = computed(() => {
    const e = edition.value;

    if (!e) {
        return null;
    }

    return e.type === 'section'
        ? { ...e.section, existant: true }
        : {
              code: e.code,
              intitule: e.intitule,
              actif: e.plan?.actif ?? true,
              existant: e.plan !== null,
          };
});

const supprimable = computed(() => {
    const e = edition.value;

    if (!e) {
        return false;
    }

    return e.type === 'section'
        ? !e.section.utilisee
        : e.plan !== null && !e.plan.sections.some((s) => s.utilisee);
});

/** Après un ajout, le curseur revient au code : on enchaîne les sections. */
function codeSuivant(plan: number) {
    // La liste se redessine d'abord avec la nouvelle section.
    setTimeout(
        () => document.getElementById(`nouvelle-section-${plan}`)?.focus(),
        50,
    );
}

function supprimer() {
    const e = edition.value;

    if (!e) {
        return;
    }

    const url =
        e.type === 'section'
            ? AnalytiqueController.destroySection(e.section.id).url
            : AnalytiqueController.destroyPlan(e.plan!.id).url;

    router.delete(url, {
        preserveScroll: true,
        onFinish: () => (edition.value = null),
    });
}
</script>

<template>
    <Head title="Plans analytiques" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="plans-analytiques"
                title="Plans analytiques"
                description="Les sections sur lesquelles vous ventilez vos charges et vos produits : services, agences, activités…"
            />
            <Button
                v-if="peutModifier && plans.length"
                size="sm"
                class="shrink-0"
                @click="nouveauPlan()"
            >
                <Plus />Nouveau plan
            </Button>
        </div>

        <InputError :message="erreurGenerale" />

        <section
            v-if="plans.length === 0"
            class="grid gap-3 rounded-xl border border-dashed p-6 text-sm"
        >
            <p class="font-medium">Aucun plan analytique pour l'instant.</p>
            <p class="text-muted-foreground">
                Un plan est une façon de découper l'organisation, ses sections
                en sont les cases. Exemple : le plan « Centres de coût » avec
                les sections Siège, Agence de Zinder et Atelier. Un seul plan
                suffit le plus souvent.
            </p>
            <div v-if="peutModifier" class="flex flex-wrap gap-2">
                <Button
                    v-for="e in exemples"
                    :key="e.code"
                    variant="outline"
                    size="sm"
                    @click="nouveauPlan(e)"
                >
                    <Plus />{{ e.intitule }}
                </Button>
                <Button variant="ghost" size="sm" @click="nouveauPlan()">
                    Autre plan…
                </Button>
            </div>
        </section>

        <section v-for="plan in plans" :key="plan.id" class="rounded-xl border">
            <header
                class="flex items-center gap-3 border-b bg-muted/50 px-3 py-2"
            >
                <span
                    class="rounded-md bg-background px-2 py-1 font-mono text-sm font-semibold"
                >
                    {{ plan.code }}
                </span>
                <h2
                    :class="
                        cn(
                            'min-w-0 flex-1 truncate font-medium',
                            !plan.actif && 'text-muted-foreground',
                        )
                    "
                >
                    {{ plan.intitule }}
                </h2>
                <Badge v-if="!plan.actif" variant="secondary">Inactif</Badge>
                <Button
                    v-if="peutModifier"
                    variant="ghost"
                    size="sm"
                    :aria-label="`Modifier le plan ${plan.intitule}`"
                    @click="modifierPlan(plan)"
                >
                    <Pencil />
                </Button>
            </header>

            <ul class="divide-y">
                <li v-for="s in plan.sections" :key="s.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-muted/50 disabled:hover:bg-transparent"
                        :disabled="!peutModifier"
                        @click="edition = { type: 'section', section: s }"
                    >
                        <span class="w-24 shrink-0 truncate font-mono text-sm">
                            {{ s.code }}
                        </span>
                        <span
                            :class="
                                cn(
                                    'min-w-0 flex-1 truncate text-sm',
                                    !s.actif && 'text-muted-foreground',
                                )
                            "
                        >
                            {{ s.intitule }}
                        </span>
                        <Badge v-if="!s.actif" variant="secondary">
                            Inactive
                        </Badge>
                    </button>
                </li>
                <li
                    v-if="plan.sections.length === 0"
                    class="px-3 py-2 text-sm text-muted-foreground"
                >
                    Aucune section : ajoutez la première ci-dessous.
                </li>
            </ul>

            <!-- Ajout rapide : code, intitulé, Entrée, et on recommence. -->
            <Form
                v-if="peutModifier"
                v-bind="AnalytiqueController.storeSection.form(plan.id)"
                :options="{ preserveScroll: true }"
                reset-on-success
                class="grid gap-1 border-t p-3"
                @success="codeSuivant(plan.id)"
                v-slot="{ errors, processing }"
            >
                <div class="grid grid-cols-[6.5rem_minmax(0,1fr)_auto] gap-2">
                    <Input
                        :id="`nouvelle-section-${plan.id}`"
                        name="code"
                        maxlength="20"
                        class="uppercase"
                        placeholder="Code"
                        :aria-label="`Code de la nouvelle section du plan ${plan.intitule}`"
                        required
                    />
                    <Input
                        name="intitule"
                        maxlength="100"
                        placeholder="Intitulé de la section"
                        :aria-label="`Intitulé de la nouvelle section du plan ${plan.intitule}`"
                        required
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                    >
                        <Plus /><span class="max-sm:sr-only">Ajouter</span>
                    </Button>
                </div>
                <InputError :message="errors.code || errors.intitule" />
            </Form>
        </section>

        <p v-if="plans.length" class="text-sm text-muted-foreground">
            Les sections sont proposées à la saisie dès qu'une ligne porte un
            compte de charge ou de produit. Le résultat se lit dans la
            <Link :href="balanceAnalytique()" class="underline"
                >balance analytique</Link
            >.
        </p>
    </div>

    <Dialog
        :open="edition !== null"
        @update:open="(v: boolean) => !v && (edition = null)"
    >
        <DialogContent v-if="edition && action && valeurs">
            <DialogHeader>
                <DialogTitle>
                    {{
                        edition.type === 'section'
                            ? `Section ${edition.section.code}`
                            : edition.plan
                              ? `Plan ${edition.plan.intitule}`
                              : 'Nouveau plan analytique'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        valeurs.existant
                            ? 'Désactivez plutôt que supprimer : les écritures déjà ventilées gardent leur analyse.'
                            : 'Donnez-lui un code court et un intitulé parlant. Vous ajouterez ses sections juste après.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="action"
                :options="{ preserveScroll: true }"
                class="grid gap-4"
                @success="edition = null"
                v-slot="{ errors, processing }"
            >
                <div class="grid grid-cols-[7rem_1fr] gap-3">
                    <div class="grid gap-2">
                        <Label for="code">Code</Label>
                        <Input
                            id="code"
                            name="code"
                            :maxlength="edition.type === 'section' ? 20 : 10"
                            class="uppercase"
                            :default-value="valeurs.code"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="intitule">Intitulé</Label>
                        <Input
                            id="intitule"
                            name="intitule"
                            maxlength="100"
                            :default-value="valeurs.intitule"
                            required
                        />
                    </div>
                </div>
                <InputError :message="errors.code || errors.intitule" />

                <label
                    v-if="valeurs.existant"
                    class="flex items-center gap-3 text-sm"
                >
                    <input type="hidden" name="actif" value="0" />
                    <input
                        type="checkbox"
                        name="actif"
                        value="1"
                        class="size-4"
                        :checked="valeurs.actif"
                    />
                    Proposé à la saisie
                </label>

                <DialogFooter class="gap-2">
                    <Button
                        v-if="valeurs.existant && supprimable"
                        type="button"
                        variant="destructive"
                        @click="supprimer"
                    >
                        Supprimer
                    </Button>
                    <Button type="submit" :disabled="processing">
                        Enregistrer
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
