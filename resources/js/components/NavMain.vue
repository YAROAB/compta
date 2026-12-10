<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { reactive, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

const props = defineProps<{
    /** Liens affichés en tête, hors groupe (tableau de bord). */
    items?: NavItem[];
    groupes: NavGroup[];
}>();

const { currentUrl } = useCurrentUrl();
const { state, isMobile } = useSidebar();

// Une page est « dans » un lien si elle est ce lien ou l'une de ses
// sous-pages (/ecritures/create), sans confondre /balance et /balance-agee.
function estActif(item: NavItem): boolean {
    const chemin = toUrl(item.href).split('?')[0];

    return (
        currentUrl.value === chemin || currentUrl.value.startsWith(`${chemin}/`)
    );
}

function contientPageCourante(groupe: NavGroup): boolean {
    return groupe.items.some(estActif);
}

// Seul le groupe de la page courante est déplié au départ ; les choix de
// l'utilisateur sont ensuite conservés d'une page à l'autre.
watch(
    currentUrl,
    () => {
        for (const groupe of props.groupes) {
            if (contientPageCourante(groupe)) {
                ouverts[groupe.title] = true;
            }
        }
    },
    { immediate: true },
);

// Barre réduite aux icônes : les titres de groupe sont masqués, on montre
// donc toutes les icônes pour que chaque module reste accessible.
function estOuvert(groupe: NavGroup): boolean {
    if (state.value === 'collapsed' && !isMobile.value) {
        return true;
    }

    return ouverts[groupe.title] ?? false;
}
</script>

<script lang="ts">
// État partagé hors du composant : il survit aux changements de page.
const ouverts = reactive<Record<string, boolean>>({});
</script>

<template>
    <SidebarGroup v-if="items?.length" class="px-2 py-0">
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="estActif(item)"
                    :tooltip="item.title"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

    <Collapsible
        v-for="groupe in groupes"
        :key="groupe.title"
        :open="estOuvert(groupe)"
        class="group/collapsible"
        @update:open="(valeur: boolean) => (ouverts[groupe.title] = valeur)"
    >
        <SidebarGroup class="px-2 py-0">
            <SidebarGroupLabel as-child>
                <CollapsibleTrigger
                    class="w-full cursor-pointer hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                >
                    {{ groupe.title }}
                    <ChevronRight
                        class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                    />
                </CollapsibleTrigger>
            </SidebarGroupLabel>
            <CollapsibleContent>
                <SidebarGroupContent>
                    <SidebarMenu>
                        <SidebarMenuItem
                            v-for="item in groupe.items"
                            :key="item.title"
                        >
                            <SidebarMenuButton
                                as-child
                                :is-active="estActif(item)"
                                :tooltip="item.title"
                            >
                                <Link :href="item.href">
                                    <component :is="item.icon" />
                                    <span>{{ item.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
