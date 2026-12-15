<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { House } from '@lucide/vue';
import { computed } from 'vue';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { dashboard } from '@/routes';
import { toUrl } from '@/lib/utils';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

type Props = {
    breadcrumbs: BreadcrumbItemType[];
};

const props = defineProps<Props>();

const page = usePage();

// Retour au tableau de bord depuis n'importe quelle page, sauf pour le rôle
// client qui n'y a pas accès, et sauf sur le tableau de bord lui-même.
const accueil = computed(
    () =>
        page.props.organisation?.role !== 'client' &&
        props.breadcrumbs.length > 0 &&
        toUrl(props.breadcrumbs[0].href) !== dashboard().url,
);
</script>

<template>
    <Breadcrumb>
        <BreadcrumbList>
            <template v-if="accueil">
                <BreadcrumbItem>
                    <BreadcrumbLink as-child>
                        <Link :href="dashboard()" aria-label="Tableau de bord">
                            <House class="size-4" />
                        </Link>
                    </BreadcrumbLink>
                </BreadcrumbItem>
                <BreadcrumbSeparator />
            </template>
            <template v-for="(item, index) in breadcrumbs" :key="index">
                <BreadcrumbItem>
                    <template v-if="index === breadcrumbs.length - 1">
                        <BreadcrumbPage>{{ item.title }}</BreadcrumbPage>
                    </template>
                    <template v-else>
                        <BreadcrumbLink as-child>
                            <Link :href="item.href">{{ item.title }}</Link>
                        </BreadcrumbLink>
                    </template>
                </BreadcrumbItem>
                <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
            </template>
        </BreadcrumbList>
    </Breadcrumb>
</template>
