<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Phone, Plus, Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFiltres } from '@/composables/useFiltres';
import { cn } from '@/lib/utils';
import { create, edit, index } from '@/routes/tiers';
import type { Option } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tiers', href: index() }],
    },
});

type Ligne = {
    id: number;
    code: string;
    nom: string;
    type: string;
    type_label: string;
    compte: string;
    telephone: string | null;
    actif: boolean;
};

const props = defineProps<{
    tiers: {
        data: Ligne[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    types: Option[];
    filtres: { q: string; type: string | null };
    peutModifier: boolean;
}>();

const recherche = ref(props.filtres.q);
const { appliquer, appliquerPlusTard } = useFiltres(index().url);

watch(recherche, (q) => appliquerPlusTard({ q, type: props.filtres.type }));

function choisirType(type: string | null) {
    appliquer({ q: recherche.value, type });
}
</script>

<template>
    <Head title="Tiers" />

    <div class="mx-auto grid w-full max-w-3xl gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="tiers"
                title="Tiers"
                description="Clients, fournisseurs, salariés et autres tiers."
            />
            <Button v-if="peutModifier" as-child size="sm" class="shrink-0">
                <Link
                    :href="
                        create({
                            query: filtres.type ? { type: filtres.type } : {},
                        })
                    "
                >
                    <Plus />Nouveau
                </Link>
            </Button>
        </div>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="recherche"
                type="search"
                placeholder="Nom, code ou NIF"
                class="pl-9"
            />
        </div>

        <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
            <button
                v-for="t in [{ value: null, label: 'Tous' }, ...types]"
                :key="t.value ?? 'tous'"
                type="button"
                :class="
                    cn(
                        'shrink-0 rounded-full border px-3 py-1 text-sm',
                        t.value === filtres.type
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted',
                    )
                "
                @click="choisirType(t.value)"
            >
                {{ t.label }}
            </button>
        </nav>

        <p
            v-if="tiers.data.length === 0"
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Aucun tiers pour l'instant.
        </p>

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="t in tiers.data" :key="t.id">
                <component
                    :is="peutModifier ? Link : 'div'"
                    :href="peutModifier ? edit(t.id).url : undefined"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <div class="min-w-0 flex-1">
                        <p
                            :class="
                                cn(
                                    'truncate font-medium',
                                    !t.actif && 'text-muted-foreground',
                                )
                            "
                        >
                            {{ t.nom }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ t.code }} · {{ t.type_label }} · {{ t.compte }}
                        </p>
                    </div>
                    <a
                        v-if="t.telephone"
                        :href="`tel:${t.telephone}`"
                        class="rounded-full p-2 hover:bg-muted"
                        :aria-label="`Appeler ${t.nom}`"
                        @click.stop
                    >
                        <Phone class="size-4" />
                    </a>
                    <Badge v-if="!t.actif" variant="secondary">Inactif</Badge>
                    <ChevronRight
                        v-if="peutModifier"
                        class="size-4 text-muted-foreground"
                    />
                </component>
            </li>
        </ul>

        <div
            v-if="tiers.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Button
                as-child
                variant="outline"
                size="sm"
                :disabled="!tiers.prev_page_url"
            >
                <Link
                    v-if="tiers.prev_page_url"
                    :href="tiers.prev_page_url"
                    preserve-scroll
                >
                    Précédent
                </Link>
                <span v-else>Précédent</span>
            </Button>
            <span class="text-muted-foreground">
                Page {{ tiers.current_page }} sur {{ tiers.last_page }}
            </span>
            <Button
                as-child
                variant="outline"
                size="sm"
                :disabled="!tiers.next_page_url"
            >
                <Link
                    v-if="tiers.next_page_url"
                    :href="tiers.next_page_url"
                    preserve-scroll
                >
                    Suivant
                </Link>
                <span v-else>Suivant</span>
            </Button>
        </div>
    </div>
</template>
