<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookText,
    ClipboardList,
    Building2,
    CalendarRange,
    Hourglass,
    LayoutGrid,
    Users,
    Library,
    NotebookPen,
    BookOpen,
    ChartPie,
    Network,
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
    Table2,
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
import {
    balance,
    balanceAnalytique,
    dashboard,
    grandLivre,
    recettesDepenses,
} from '@/routes';
import { index as budget } from '@/routes/budget';
import { index as accesClients } from '@/routes/acces-clients';
import { index as audit } from '@/routes/audit';
import { index as comptes } from '@/routes/comptes';
import { index as depot } from '@/routes/depot';
import { index as ecritures } from '@/routes/ecritures';
import { index as etats } from '@/routes/etats';
import { index as pieces } from '@/routes/pieces';
import { index as plansAnalytiques } from '@/routes/plans-analytiques';
import { index as projets } from '@/routes/projets';
import { index as exercices } from '@/routes/exercices';
import { index as imports } from '@/routes/imports';
import { index as journaux } from '@/routes/journaux';
import { index as journauxSaisie } from '@/routes/journaux-saisie';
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
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const role = computed(() => page.props.organisation?.role ?? null);

const accueil: NavItem[] = [
    { title: 'Tableau de bord', href: dashboard(), icon: LayoutGrid },
];

// Les trois familles que connaît un habitué de Sage : ce que l'on fait
// (Traitement), ce que l'on édite (États), ce que l'on paramètre (Structure).
const groupes = computed<NavGroup[]>(() => {
    if (role.value === 'client') {
        return [
            {
                title: 'Espace client',
                items: [
                    { title: 'Mes pièces', href: depot(), icon: Inbox },
                    {
                        title: 'Organisations',
                        href: organisations(),
                        icon: Building2,
                    },
                ],
            },
        ];
    }

    const structure: NavItem[] = [
        { title: 'Plan comptable', href: comptes(), icon: BookText },
        { title: 'Plan tiers', href: tiers(), icon: Users },
        { title: 'Codes journaux', href: journaux(), icon: Library },
        {
            title: 'Plans analytiques',
            href: plansAnalytiques(),
            icon: Network,
        },
        { title: 'Import de données', href: imports(), icon: Upload },
    ];

    // Piste d'audit : administrateur, comptable et auditeur.
    if (['admin', 'comptable', 'auditeur'].includes(role.value ?? '')) {
        structure.push({
            title: "Piste d'audit",
            href: audit(),
            icon: ShieldCheck,
        });
    }

    if (role.value === 'admin') {
        structure.push({
            title: 'Accès clients',
            href: accesClients(),
            icon: UserPlus,
        });
    }

    structure.push({
        title: 'Organisations',
        href: organisations(),
        icon: Building2,
    });

    return [
        {
            title: 'Traitement',
            items: [
                {
                    title: 'Journaux de saisie',
                    href: journauxSaisie(),
                    icon: Table2,
                },
                { title: 'Écritures', href: ecritures(), icon: NotebookPen },
                { title: 'Factures et devis', href: ventes(), icon: FileText },
                { title: 'Pièces à traiter', href: pieces(), icon: Inbox },
                {
                    title: 'Interrogation et lettrage',
                    href: lettrage(),
                    icon: Link2,
                },
                {
                    title: 'Rapprochement bancaire',
                    href: rapprochement(),
                    icon: Landmark,
                },
                {
                    title: 'Mobile money',
                    href: mobileMoney(),
                    icon: Smartphone,
                },
                { title: 'TVA', href: tva(), icon: Receipt },
                {
                    title: 'Déclarations du mois',
                    href: declarations(),
                    icon: ClipboardList,
                },
                {
                    title: 'Immobilisations',
                    href: immobilisations(),
                    icon: Warehouse,
                },
                {
                    title: 'Exercices et clôture',
                    href: exercices(),
                    icon: CalendarRange,
                },
            ],
        },
        {
            title: 'États',
            items: [
                { title: 'Grand livre', href: grandLivre(), icon: BookOpen },
                { title: 'Balance', href: balance(), icon: Scale },
                { title: 'Balance âgée', href: balanceAgee(), icon: Hourglass },
                {
                    title: 'Balance analytique',
                    href: balanceAnalytique(),
                    icon: ChartPie,
                },
                {
                    title: 'Recettes et dépenses',
                    href: recettesDepenses(),
                    icon: Wallet,
                },
                {
                    title: 'États financiers',
                    href: etats(),
                    icon: FileSpreadsheet,
                },
                {
                    title: 'Prévision de trésorerie',
                    href: tresorerie(),
                    icon: TrendingUp,
                },
                { title: 'Budget', href: budget(), icon: PiggyBank },
                { title: 'Projets', href: projets(), icon: FolderKanban },
            ],
        },
        // Le paramétrage sert peu au quotidien : replié au départ.
        { title: 'Structure', replie: true, items: structure },
    ];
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
            <NavMain
                :items="role === 'client' ? [] : accueil"
                :groupes="groupes"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
