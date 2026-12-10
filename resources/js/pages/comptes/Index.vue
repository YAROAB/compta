<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CompteController from '@/actions/App/Http/Controllers/Comptabilite/CompteController';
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
import { useFiltres } from '@/composables/useFiltres';
import { cn } from '@/lib/utils';
import { index } from '@/routes/comptes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Plan comptable', href: index() }],
    },
});

type Compte = {
    id: number;
    numero: string;
    libelle: string;
    niveau: number;
    regroupement: boolean;
    lettrable: boolean;
    actif: boolean;
    personnalise: boolean;
};

const props = defineProps<{
    comptes: Compte[];
    classes: { numero: number; libelle: string }[];
    filtres: { q: string; classe: number | null };
    peutModifier: boolean;
}>();

const recherche = ref(props.filtres.q);
const { appliquer, appliquerPlusTard } = useFiltres(index().url);

watch(recherche, (q) =>
    appliquerPlusTard({ q, classe: q ? null : props.filtres.classe }),
);

function choisirClasse(classe: number) {
    recherche.value = '';
    appliquer({ classe });
}

const selection = ref<Compte | null>(null);
const creation = ref(false);

function ouvrir(compte: Compte) {
    if (props.peutModifier) {
        selection.value = compte;
    }
}

function supprimer(compte: Compte) {
    router.delete(CompteController.destroy(compte.id).url, {
        preserveScroll: true,
        onSuccess: () => (selection.value = null),
    });
}

const page = usePage();
const norme = computed(() =>
    page.props.organisation?.referentiel === 'sycebnl'
        ? 'SYCEBNL'
        : 'SYSCOHADA révisé',
);
</script>

<template>
    <Head title="Plan comptable" />

    <div class="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="plan-comptable"
                title="Plan comptable"
                :description="`${norme}. Créez vos sous-comptes pour détailler banques, caisses ou charges.`"
            />
            <Button
                v-if="peutModifier"
                size="sm"
                class="shrink-0"
                @click="creation = true"
            >
                <Plus />Sous-compte
            </Button>
        </div>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="recherche"
                type="search"
                inputmode="search"
                placeholder="Numéro ou libellé (ex. 521, caisse)"
                class="pl-9"
            />
        </div>

        <nav
            v-if="!recherche"
            class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1"
            aria-label="Classes de comptes"
        >
            <button
                v-for="c in classes"
                :key="c.numero"
                type="button"
                :title="c.libelle"
                :class="
                    cn(
                        'shrink-0 rounded-full border px-3 py-1 text-sm',
                        c.numero === filtres.classe
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted',
                    )
                "
                @click="choisirClasse(c.numero)"
            >
                Classe {{ c.numero }}
            </button>
        </nav>

        <p
            v-if="comptes.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucun compte ne correspond à cette recherche.
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="c in comptes" :key="c.id">
                <button
                    type="button"
                    class="flex w-full items-start gap-3 px-3 py-2 text-left hover:bg-muted/50 disabled:hover:bg-transparent"
                    :disabled="!peutModifier"
                    @click="ouvrir(c)"
                >
                    <span
                        :class="
                            cn(
                                'w-20 shrink-0 font-mono text-sm tabular-nums',
                                c.regroupement && 'font-semibold',
                            )
                        "
                        :style="{
                            paddingLeft: `${Math.max(0, c.niveau - 1) * 0.4}rem`,
                        }"
                    >
                        {{ c.numero }}
                    </span>
                    <span
                        :class="
                            cn(
                                'min-w-0 flex-1 text-sm',
                                c.niveau <= 2 && 'font-semibold',
                                !c.actif &&
                                    'text-muted-foreground line-through',
                            )
                        "
                    >
                        {{ c.libelle }}
                    </span>
                    <span class="flex shrink-0 gap-1">
                        <Badge v-if="c.lettrable" variant="outline">L</Badge>
                        <Badge v-if="c.personnalise" variant="secondary">
                            Perso
                        </Badge>
                    </span>
                </button>
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            En gras : comptes de regroupement (pas de saisie directe). L :
            compte lettrable (le lettrage se paramètre par compte de détail).
        </p>
    </div>

    <Dialog
        :open="selection !== null"
        @update:open="(v: boolean) => !v && (selection = null)"
    >
        <DialogContent v-if="selection">
            <DialogHeader>
                <DialogTitle>Compte {{ selection.numero }}</DialogTitle>
                <DialogDescription>
                    {{
                        selection.regroupement
                            ? 'Compte de regroupement : la saisie se fait sur ses sous-comptes.'
                            : 'Compte ouvert à la saisie.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="CompteController.update.form(selection.id)"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                @success="selection = null"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="libelle-compte">Libellé</Label>
                    <Input
                        id="libelle-compte"
                        name="libelle"
                        :default-value="selection.libelle"
                        required
                    />
                    <InputError :message="errors.libelle" />
                </div>
                <label class="flex items-center gap-3 text-sm">
                    <input type="hidden" name="lettrable" value="0" />
                    <input
                        type="checkbox"
                        name="lettrable"
                        value="1"
                        class="size-4"
                        :checked="selection.lettrable"
                        :disabled="selection.regroupement"
                    />
                    Compte lettrable
                </label>
                <InputError :message="errors.lettrable" />
                <label class="flex items-center gap-3 text-sm">
                    <input type="hidden" name="actif" value="0" />
                    <input
                        type="checkbox"
                        name="actif"
                        value="1"
                        class="size-4"
                        :checked="selection.actif"
                    />
                    Compte actif
                </label>
                <DialogFooter class="gap-2">
                    <Button
                        v-if="selection.personnalise"
                        type="button"
                        variant="destructive"
                        @click="supprimer(selection)"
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

    <Dialog v-model:open="creation">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Nouveau sous-compte</DialogTitle>
                <DialogDescription>
                    Le numéro prolonge un compte existant, par exemple 521101
                    sous 5211 pour une banque.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="CompteController.store.form()"
                class="grid gap-4"
                @success="creation = false"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="numero">Numéro</Label>
                    <Input
                        id="numero"
                        name="numero"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        maxlength="12"
                        required
                    />
                    <InputError :message="errors.numero" />
                </div>
                <div class="grid gap-2">
                    <Label for="libelle">Libellé</Label>
                    <Input id="libelle" name="libelle" required />
                    <InputError :message="errors.libelle" />
                </div>
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        Créer le compte
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
