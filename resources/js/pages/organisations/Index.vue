<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, LayoutList, Plus } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as dossiers } from '@/routes/dossiers';
import { create, edit, index, switchMethod } from '@/routes/organisations';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Organisations', href: index() }],
    },
});

defineProps<{
    organisations: {
        id: number;
        nom: string;
        sigle: string | null;
        referentiel: string;
        role: string;
        peut_modifier: boolean;
    }[];
}>();

const page = usePage();
const courante = computed(() => page.props.organisation?.id);

function choisir(id: number) {
    router.visit(switchMethod(id));
}
</script>

<template>
    <Head title="Organisations" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                aide="organisations"
                title="Organisations"
                description="Choisissez l'organisation sur laquelle travailler."
            />
            <div class="flex flex-wrap justify-end gap-2">
                <Button
                    v-if="organisations.length > 1"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="dossiers()"><LayoutList />Dossiers</Link>
                </Button>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Nouvelle</Link>
                </Button>
            </div>
        </div>

        <ul class="divide-y rounded-xl border">
            <li
                v-for="o in organisations"
                :key="o.id"
                class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
            >
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">
                        {{ o.nom }}
                        <span v-if="o.sigle" class="text-muted-foreground">
                            ({{ o.sigle }})
                        </span>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ o.referentiel }} · {{ o.role }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Badge v-if="o.id === courante" variant="secondary">
                        <Check class="size-3" />Active
                    </Badge>
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="choisir(o.id)"
                    >
                        Travailler dessus
                    </Button>
                    <Button
                        v-if="o.peut_modifier"
                        as-child
                        size="sm"
                        variant="ghost"
                    >
                        <Link :href="edit(o.id)">Modifier</Link>
                    </Button>
                </div>
            </li>
        </ul>
    </div>
</template>
