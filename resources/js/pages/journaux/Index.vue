<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import JournalController from '@/actions/App/Http/Controllers/Comptabilite/JournalController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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
import { index } from '@/routes/journaux';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Journaux', href: index() }],
    },
});

type Journal = {
    id: number;
    code: string;
    libelle: string;
    type: string;
    type_label: string;
    compte_id: number | null;
    compte: string | null;
    actif: boolean;
    nombre_ecritures: number;
    nombre_brouillard: number;
};

const props = defineProps<{
    journaux: Journal[];
    types: Option[];
    comptesTresorerie: Option[];
    peutModifier: boolean;
}>();

const page = usePage();
const erreurGenerale = computed(
    () => (page.props.errors as Record<string, string>).journal,
);

// null : fermé ; 'nouveau' : création ; sinon le journal modifié.
const edition = ref<Journal | 'nouveau' | null>(null);
const type = ref('operations_diverses');

const journalEdite = computed(() =>
    edition.value && edition.value !== 'nouveau' ? edition.value : null,
);
const verrouille = computed(
    () => (journalEdite.value?.nombre_ecritures ?? 0) > 0,
);

function ouvrir(journal: Journal | 'nouveau') {
    if (!props.peutModifier) {
        return;
    }

    edition.value = journal;
    type.value = journal === 'nouveau' ? 'operations_diverses' : journal.type;
}

const action = computed(() =>
    journalEdite.value
        ? JournalController.update.form(journalEdite.value.id)
        : JournalController.store.form(),
);

function supprimer(journal: Journal) {
    router.delete(JournalController.destroy(journal.id).url, {
        onSuccess: () => (edition.value = null),
    });
}
</script>

<template>
    <Head title="Journaux" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="journaux"
                title="Journaux"
                description="Chaque écriture est passée dans un journal et numérotée dans sa suite."
            />
            <Button
                v-if="peutModifier"
                size="sm"
                class="shrink-0"
                @click="ouvrir('nouveau')"
            >
                <Plus />Nouveau
            </Button>
        </div>

        <InputError :message="erreurGenerale" />

        <ul class="divide-y rounded-xl border">
            <li v-for="j in journaux" :key="j.id">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 p-3 text-left hover:bg-muted/50 disabled:hover:bg-transparent"
                    :disabled="!peutModifier"
                    @click="ouvrir(j)"
                >
                    <span
                        class="flex h-9 w-12 shrink-0 items-center justify-center rounded-md bg-muted font-mono text-sm font-semibold"
                    >
                        {{ j.code }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p
                            :class="
                                cn(
                                    'truncate font-medium',
                                    !j.actif && 'text-muted-foreground',
                                )
                            "
                        >
                            {{ j.libelle }}
                        </p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ j.type_label
                            }}{{ j.compte ? ` · ${j.compte}` : '' }}
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="text-sm tabular-nums">
                            {{ j.nombre_ecritures }}
                        </span>
                        <Badge
                            v-if="j.nombre_brouillard"
                            variant="outline"
                            class="border-amber-400 text-amber-700 dark:text-amber-300"
                        >
                            {{ j.nombre_brouillard }} brouillard
                        </Badge>
                        <Badge v-if="!j.actif" variant="secondary">
                            Inactif
                        </Badge>
                    </div>
                </button>
            </li>
        </ul>
    </div>

    <Dialog
        :open="edition !== null"
        @update:open="(v: boolean) => !v && (edition = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {{
                        journalEdite
                            ? `Journal ${journalEdite.code}`
                            : 'Nouveau journal'
                    }}
                </DialogTitle>
                <DialogDescription v-if="verrouille">
                    Ce journal contient des écritures : son code et son type ne
                    changent plus.
                </DialogDescription>
                <DialogDescription v-else>
                    Un journal de trésorerie est rattaché à un compte de banque
                    ou de caisse.
                </DialogDescription>
            </DialogHeader>

            <Form
                :key="journalEdite?.id ?? 'nouveau'"
                v-bind="action"
                class="grid gap-4"
                @success="edition = null"
                v-slot="{ errors, processing }"
            >
                <div class="grid grid-cols-[6rem_1fr] gap-3">
                    <div class="grid gap-2">
                        <Label for="code">Code</Label>
                        <Input
                            id="code"
                            name="code"
                            maxlength="6"
                            class="uppercase"
                            :default-value="journalEdite?.code"
                            :readonly="verrouille"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="libelle">Libellé</Label>
                        <Input
                            id="libelle"
                            name="libelle"
                            :default-value="journalEdite?.libelle"
                            required
                        />
                    </div>
                </div>
                <InputError :message="errors.code || errors.libelle" />

                <div class="grid gap-2">
                    <Label for="type">Type</Label>
                    <NativeSelect
                        v-if="!verrouille"
                        id="type"
                        v-model="type"
                        name="type"
                        :options="types"
                    />
                    <template v-else>
                        <input type="hidden" name="type" :value="type" />
                        <p class="text-sm">{{ journalEdite?.type_label }}</p>
                    </template>
                    <InputError :message="errors.type" />
                </div>

                <div v-if="type === 'tresorerie'" class="grid gap-2">
                    <Label for="compte_id">Compte de trésorerie</Label>
                    <NativeSelect
                        id="compte_id"
                        name="compte_id"
                        :options="comptesTresorerie"
                        :default-value="
                            journalEdite?.compte_id
                                ? String(journalEdite.compte_id)
                                : null
                        "
                        placeholder="Choisir un compte"
                    />
                    <InputError :message="errors.compte_id" />
                </div>

                <label
                    v-if="journalEdite"
                    class="flex items-center gap-3 text-sm"
                >
                    <input type="hidden" name="actif" value="0" />
                    <input
                        type="checkbox"
                        name="actif"
                        value="1"
                        class="size-4"
                        :checked="journalEdite.actif"
                    />
                    Journal actif
                </label>

                <DialogFooter class="gap-2">
                    <Button
                        v-if="journalEdite && !verrouille"
                        type="button"
                        variant="destructive"
                        @click="supprimer(journalEdite)"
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
