import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BookOpen,
    ClipboardCheck,
    FolderGit2,
    LayoutGrid,
    ShieldCheck,
    SlidersHorizontal,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { accessControl, dashboard } from '@/routes';
import { index as attendancesIndex } from '@/routes/dining/attendances';
import { index as cashIndex } from '@/routes/dining/cash';
import { index as pensionersIndex } from '@/routes/dining/pensioners';
import { index as reportsIndex } from '@/routes/dining/reports';
import { edit as diningSettingsEdit } from '@/routes/dining/settings';
import type { NavItem } from '@/types';

const footerNavItems: NavItem[] = [
    {
        title: 'Repositorio',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentación',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const dining = auth.dining;

    const mainNavItems: NavItem[] = [
        {
            title: 'Panel principal',
            href: dashboard(),
            icon: LayoutGrid,
        },
        ...(dining?.canViewAttendances
            ? [
                  {
                      title: 'Atenciones',
                      href: attendancesIndex(),
                      icon: ClipboardCheck,
                  },
              ]
            : []),
        ...(dining?.canViewPensioners
            ? [
                  {
                      title: 'Pensionistas',
                      href: pensionersIndex(),
                      icon: Users,
                  },
              ]
            : []),
        ...(dining?.canViewCash
            ? [
                  {
                      title: 'Caja',
                      href: cashIndex(),
                      icon: Wallet,
                  },
              ]
            : []),
        ...(dining?.canViewReports
            ? [
                  {
                      title: 'Reportes',
                      href: reportsIndex(),
                      icon: BarChart3,
                  },
              ]
            : []),
        ...(dining?.canManageSettings
            ? [
                  {
                      title: 'Tarifas',
                      href: diningSettingsEdit(),
                      icon: SlidersHorizontal,
                  },
              ]
            : []),
        ...(auth.canManageAccess
            ? [
                  {
                      title: 'Control de acceso',
                      href: accessControl(),
                      icon: ShieldCheck,
                  },
              ]
            : []),
    ];

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className="[&_[data-sidebar=sidebar]]:rounded-xl [&_[data-sidebar=sidebar]]:border [&_[data-sidebar=sidebar]]:border-sidebar-border [&_[data-sidebar=sidebar]]:bg-card dark:[&_[data-sidebar=sidebar]]:bg-background"
        >
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
