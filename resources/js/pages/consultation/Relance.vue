<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Copy, Mail, MessageCircle, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMontant } from '@/lib/format';
import { index } from '@/routes/balance-agee';
import { show } from '@/routes/relances';
import type { Option } from '@/types';

type Coordonnees = {
    nom: string;
    adresse: string | null;
    ville: string | null;
    telephone: string | null;
    email: string | null;
};

const props = defineProps<{
    arrete: string;
    niveau: number;
    niveaux: Option[];
    emetteur: Coordonnees & {
        sigle: string | null;
        nif: string | null;
        rccm: string | null;
        pays: string;
    };
    tiers: Coordonnees & { id: number; code: string };
    pieces: {
        ligne_id: number;
        date: string;
        numero: string | null;
        reference: string | null;
        libelle: string;
        montant: number;
        reste: number;
        age: number;
    }[];
    total: number;
    lettre: { objet: string; paragraphes: string[] } | null;
    message: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Balance âgée', href: index() },
            { title: 'Relance', href: '#' },
        ],
    },
});

function changerNiveau(niveau: string) {
    router.get(
        show(props.tiers.id).url,
        { arrete: props.arrete, niveau },
        { preserveScroll: true, replace: true },
    );
}

const imprimer = () => window.print();

const copie = ref(false);

async function copier() {
    if (!props.message) {
        return;
    }

    await navigator.clipboard.writeText(props.message);
    copie.value = true;
    setTimeout(() => (copie.value = false), 2000);
}

/** Numéro au format international pour WhatsApp (Niger : +227 par défaut). */
const whatsapp = computed(() => {
    const chiffres = (props.tiers.telephone ?? '').replace(/\D/g, '');

    if (!chiffres || !props.message) {
        return null;
    }

    const numero = chiffres.length === 8 ? `227${chiffres}` : chiffres;

    return `https://wa.me/${numero}?text=${encodeURIComponent(props.message)}`;
});

const courriel = computed(() =>
    props.tiers.email && props.message && props.lettre
        ? `mailto:${props.tiers.email}?subject=${encodeURIComponent(props.lettre.objet)}&body=${encodeURIComponent(props.message)}`
        : null,
);

const lieu = computed(() => props.emetteur.ville ?? props.emetteur.pays);
</script>

<template>
    <Head :title="`Relance · ${tiers.nom}`" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="grid gap-2 print:hidden">
            <Heading
                aide="relance"
                :title="`Relancer ${tiers.nom}`"
                :description="`Solde dû au ${formatDate(arrete)} : ${formatMontant(total)}`"
            />
            <NativeSelect
                aria-label="Niveau de relance"
                :model-value="String(niveau)"
                :options="niveaux"
                @update:model-value="changerNiveau"
            />
        </div>

        <p
            v-if="!lettre"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Ce client ne doit rien à cette date.
        </p>

        <template v-else>
            <section class="grid gap-2 rounded-xl border p-3 print:hidden">
                <h2 class="font-medium">Message à envoyer</h2>
                <pre
                    class="rounded-lg bg-muted p-3 font-sans text-sm whitespace-pre-wrap"
                    >{{ message }}</pre>
                <div class="flex flex-wrap gap-2">
                    <Button size="sm" @click="copier">
                        <component :is="copie ? Check : Copy" />
                        {{ copie ? 'Copié' : 'Copier' }}
                    </Button>
                    <Button
                        v-if="whatsapp"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a :href="whatsapp" target="_blank" rel="noopener">
                            <MessageCircle /> WhatsApp
                        </a>
                    </Button>
                    <Button
                        v-if="courriel"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a :href="courriel"><Mail /> Courriel</a>
                    </Button>
                    <Button variant="outline" size="sm" @click="imprimer">
                        <Printer /> Imprimer la lettre (PDF)
                    </Button>
                </div>
            </section>

            <!-- Lettre : visible à l'écran, seule à l'impression. -->
            <article
                class="grid gap-4 rounded-xl border bg-white p-6 text-sm text-black print:border-0 print:p-0 print:text-[10pt]"
            >
                <header class="flex justify-between gap-4">
                    <div>
                        <p class="font-semibold">{{ emetteur.nom }}</p>
                        <p v-if="emetteur.adresse">{{ emetteur.adresse }}</p>
                        <p>
                            {{
                                [emetteur.ville, emetteur.pays]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                        <p v-if="emetteur.telephone">
                            Tél. {{ emetteur.telephone }}
                        </p>
                        <p v-if="emetteur.email">{{ emetteur.email }}</p>
                        <p v-if="emetteur.nif" class="text-xs">
                            NIF {{ emetteur.nif }}
                        </p>
                        <p v-if="emetteur.rccm" class="text-xs">
                            RCCM {{ emetteur.rccm }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold">{{ tiers.nom }}</p>
                        <p v-if="tiers.adresse">{{ tiers.adresse }}</p>
                        <p v-if="tiers.ville">{{ tiers.ville }}</p>
                        <p class="text-xs">Réf. client {{ tiers.code }}</p>
                    </div>
                </header>

                <p class="text-right">
                    {{ lieu }}, le {{ formatDate(arrete) }}
                </p>

                <p>
                    <span class="font-semibold">Objet :</span>
                    {{ lettre.objet }}
                </p>

                <p>Madame, Monsieur,</p>
                <p
                    v-for="(p, i) in lettre.paragraphes.slice(0, 1)"
                    :key="`a${i}`"
                >
                    {{ p }}
                </p>

                <table class="w-full tabular-nums">
                    <thead>
                        <tr class="border-b border-black/40 text-left text-xs">
                            <th class="py-1 font-medium">Date</th>
                            <th class="py-1 pl-2 font-medium">Pièce</th>
                            <th
                                class="hidden py-1 pl-2 text-right font-medium sm:table-cell print:table-cell"
                            >
                                Montant
                            </th>
                            <th class="py-1 text-right font-medium">
                                Reste dû
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in pieces"
                            :key="p.ligne_id"
                            class="border-b border-black/10"
                        >
                            <td class="py-1 whitespace-nowrap">
                                {{ formatDate(p.date) }}
                            </td>
                            <td class="py-1 pl-2">
                                {{ p.reference ?? p.numero }}
                                <span class="block text-xs text-black/60">{{
                                    p.libelle
                                }}</span>
                            </td>
                            <td
                                class="hidden py-1 pl-2 text-right sm:table-cell print:table-cell"
                            >
                                {{ formatMontant(p.montant) }}
                            </td>
                            <td class="py-1 pl-2 text-right whitespace-nowrap">
                                {{ formatMontant(p.reste) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <td class="py-1" colspan="2">Total dû</td>
                            <td class="hidden sm:table-cell print:table-cell" />
                            <td class="py-1 pl-2 text-right whitespace-nowrap">
                                {{ formatMontant(total) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>

                <p v-for="(p, i) in lettre.paragraphes.slice(1)" :key="`b${i}`">
                    {{ p }}
                </p>

                <p>
                    Nous vous prions d'agréer, Madame, Monsieur, l'expression de
                    nos salutations distinguées.
                </p>

                <p class="mt-8 text-right">La Direction</p>
            </article>
        </template>
    </div>
</template>
