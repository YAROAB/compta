<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { cn } from '@/lib/utils';
import type { CompteCompact } from '@/types';

/**
 * Choix d'un compte par numéro ou par libellé. Taper « 571 » propose les
 * comptes qui commencent par 571, taper « caisse » cherche dans les libellés.
 */
const props = defineProps<{
    comptes: CompteCompact[];
    id?: string;
    invalide?: boolean;
}>();

const modele = defineModel<number | null>({ required: true });

const LIMITE = 40;

const sansAccents = (texte: string) =>
    texte
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .replace(/\./g, '')
        .toLowerCase();

const index = computed(() =>
    props.comptes.map(([id, numero, libelle]) => ({
        id,
        numero,
        libelle,
        recherche: sansAccents(libelle),
    })),
);

const selection = computed(
    () => index.value.find((c) => c.id === modele.value) ?? null,
);

const affichage = (c: { numero: string; libelle: string } | null) =>
    c ? `${c.numero} ${c.libelle}` : '';

const saisie = ref(affichage(selection.value));
const ouvert = ref(false);
const actif = ref(0);

watch(selection, (c) => {
    if (!ouvert.value) {
        saisie.value = affichage(c);
    }
});

const resultats = computed(() => {
    const q = saisie.value.trim();

    if (q === '' || q === affichage(selection.value)) {
        return index.value.slice(0, LIMITE);
    }

    if (/^\d+$/.test(q)) {
        return index.value
            .filter((c) => c.numero.startsWith(q))
            .slice(0, LIMITE);
    }

    const mots = sansAccents(q).split(/\s+/);

    return index.value
        .filter((c) =>
            mots.every(
                (m) => c.recherche.includes(m) || c.numero.startsWith(m),
            ),
        )
        .slice(0, LIMITE);
});

watch(resultats, () => (actif.value = 0));

function ouvrir(evenement: FocusEvent) {
    ouvert.value = true;
    (evenement.target as HTMLInputElement).select();
}

function choisir(id: number) {
    modele.value = id;
    saisie.value = affichage(index.value.find((c) => c.id === id) ?? null);
    ouvert.value = false;
}

function fermer() {
    ouvert.value = false;
    saisie.value = affichage(selection.value);
}

function clavier(evenement: KeyboardEvent) {
    if (!ouvert.value) {
        ouvert.value = true;
    }

    if (evenement.key === 'ArrowDown') {
        actif.value = Math.min(actif.value + 1, resultats.value.length - 1);
        evenement.preventDefault();
    } else if (evenement.key === 'ArrowUp') {
        actif.value = Math.max(actif.value - 1, 0);
        evenement.preventDefault();
    } else if (evenement.key === 'Enter') {
        const compte = resultats.value[actif.value];

        if (compte) {
            evenement.preventDefault();
            choisir(compte.id);
        }
    } else if (evenement.key === 'Escape') {
        fermer();
    }
}
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            v-model="saisie"
            type="text"
            role="combobox"
            autocomplete="off"
            enterkeyhint="next"
            placeholder="Compte : numéro ou libellé"
            :aria-expanded="ouvert"
            :aria-invalid="invalide || undefined"
            :class="
                cn(
                    'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30',
                    invalide &&
                        'border-destructive ring-destructive/20 dark:ring-destructive/40',
                )
            "
            @focus="ouvrir"
            @blur="fermer"
            @keydown="clavier"
        />
        <ul
            v-if="ouvert"
            role="listbox"
            class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover py-1 text-sm shadow-lg"
        >
            <li
                v-if="resultats.length === 0"
                class="px-3 py-2 text-muted-foreground"
            >
                Aucun compte imputable ne correspond.
            </li>
            <li
                v-for="(c, i) in resultats"
                :key="c.id"
                role="option"
                :aria-selected="i === actif"
                :class="
                    cn(
                        'flex cursor-pointer gap-2 px-3 py-2',
                        i === actif && 'bg-accent text-accent-foreground',
                    )
                "
                @mousedown.prevent="choisir(c.id)"
                @mouseenter="actif = i"
            >
                <span class="w-16 shrink-0 font-mono tabular-nums">
                    {{ c.numero }}
                </span>
                <span class="min-w-0 flex-1">{{ c.libelle }}</span>
            </li>
        </ul>
    </div>
</template>
