<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookText,
    Building2,
    CalendarRange,
    Hourglass,
    LayoutGrid,
    Users,
    Library,
    NotebookPen,
    BookOpen,
    Landmark,
    Link2,
    Scale,
    Receipt,
    FileText,
    FileSpreadsheet,
    FolderKanban,
    Upload,
    Wallet,
    PiggyBank,
    TrendingUp,
    Warehouse,
    Inbox,
    UserPlus,
    ShieldCheck,
    Smartphone,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import OrganisationSwitcher from '@/components/OrganisationSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { balance, dashboard, grandLivre, recettesDepenses } from '@/routes';
import { index as budget } from '@/routes/budget';
import { index as accesClients } from '@/routes/acces-clients';
import { index as audit } from '@/routes/audit';
import { index as comptes } from '@/routes/comptes';
import { index as depot } from '@/routes/depot';
import { index as ecritures } from '@/routes/ecritures';
import { index as etats } from '@/routes/etats';
import { index as pieces } from '@/routes/pieces';
import { index as projets } from '@/routes/projets';
import { index as exercices } from '@/routes/exercices';
import { index as imports } from '@/routes/imports';
import { index as journaux } from '@/routes/journaux';
import { index as balanceAgee } from '@/routes/balance-agee';
import { index as lettrage } from '@/routes/lettrage';
import { index as immobilisations } from '@/routes/immobilisations';
import { mobileMoney } from '@/routes/releves';
import { index as rapprochement } from '@/routes/rapprochement';
import { index as tresorerie } from '@/routes/tresorerie';
import { index as tva } from '@/routes/tva';
import { index as declarations } from '@/routes/declarations';
import { index as ventes } from '@/routes/ventes';
import { index as organisations } from '@/routes/organisations';
import { index as tiers } from '@/routes/tiers';
import type { NavItem } from '@/types';

const page = usePage();
const role = computed(() => page.props.organisation?.role ?? null);

const navComptable: NavItem[] = [
    { title: 'Tableau de bord', href: dashboard(), icon: LayoutGrid },
    { title: 'Écritures', href: ecritures(), icon: NotebookPen },
    { title: 'Factures et devis', href: ventes(), icon: FileText },
    { title: 'Pièces à traiter', href: pieces(), icon: Inbox },
    { title: 'Grand livre', href: grandLivre(), icon: BookOpen },
    { title: 'Balance', href: balance(), icon: Scale },
    { title: 'Recettes et dépenses', href: recettesDepenses(), icon: Wallet },
    { title: 'Lettrage', href: lettrage(), icon: Link2 },
    { title: 'Balance âgée', href: balanceAgee(), icon: Hourglass },
    { title: 'Mobile money', href: mobileMoney(), icon: Smartphone },
    { title: 'Rapprochement bancaire', href: rapprochement(), icon: Landmark },
    { title: 'Prévision de trésorerie', href: tresorerie(), icon: TrendingUp },
    { title: 'Budget', href: budget(), icon: PiggyBank },
    { title: 'TVA', href: tva(), icon: Receipt },
    { title: 'Déclarations du mois', href: declarations(), icon: FileText },
    { title: 'Immobilisations', href: immobilisations(), icon: Warehouse },
    { title: 'États financiers', href: etats(), icon: FileSpreadsheet },
    { title: 'Projets', href: projets(), icon: FolderKanban },
    { title: 'Journaux', href: journaux(), icon: Library },
    { title: 'Plan comptable', href: comptes(), icon: BookText },
    { title: 'Tiers', href: tiers(), icon: Users },
    { title: 'Exercices', href: exercices(), icon: CalendarRange },
    { title: 'Import Excel', href: imports(), icon: Upload },
    { title: 'Organisations', href: organisations(), icon: Building2 },
];

const mainNavItems = computed<NavItem[]>(() => {
    if (role.value === 'client') {
        return [
            { title: 'Mes pièces', href: depot(), icon: Inbox },
            { title: 'Organisations', href: organisations(), icon: Building2 },
        ];
    }

    // Piste d'audit : administrateur, comptable et auditeur.
    const items = ['admin', 'comptable', 'auditeur'].includes(role.value ?? '')
        ? [
              ...navComptable.slice(0, -1),
              { title: "Piste d'audit", href: audit(), icon: ShieldCheck },
              ...navComptable.slice(-1),
          ]
        : navComptable;

    return role.value === 'admin'
        ? [
              ...items,
              { title: 'Accès clients', href: accesClients(), icon: UserPlus },
          ]
        : items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="role === 'client' ? depot() : dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <OrganisationSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
