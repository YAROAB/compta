<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Building2, Check, ChevronsUpDown, Plus } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { create, switchMethod } from '@/routes/organisations';

const page = usePage();
const courante = computed(() => page.props.organisation);
const organisations = computed(() => page.props.organisations ?? []);
const { isMobile } = useSidebar();

function choisir(id: number) {
    if (id !== courante.value?.id) {
        router.visit(switchMethod(id));
    }
}
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="border data-[state=open]:bg-sidebar-accent"
                        tooltip="Organisation"
                    >
                        <Building2 class="size-4" />
                        <div
                            class="grid flex-1 text-left text-sm leading-tight"
                        >
                            <span class="truncate font-medium">
                                {{ courante?.nom ?? 'Aucune organisation' }}
                            </span>
                            <span
                                v-if="courante"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ courante.referentiel_label }}
                            </span>
                        </div>
                        <ChevronsUpDown class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56"
                    :side="isMobile ? 'bottom' : 'right'"
                    align="start"
                >
                    <DropdownMenuLabel class="text-xs text-muted-foreground">
                        Organisations
                    </DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="o in organisations"
                        :key="o.id"
                        @select="choisir(o.id)"
                    >
                        <span class="truncate">{{ o.nom }}</span>
                        <Check
                            v-if="o.id === courante?.id"
                            class="ml-auto size-4"
                        />
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link :href="create()" class="w-full">
                            <Plus class="size-4" />Nouvelle organisation
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
