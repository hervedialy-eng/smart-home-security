import { Link, usePage } from '@inertiajs/react';
import { Activity, BellRing, Cctv, LayoutGrid, Video } from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
import { dashboard } from '@/routes';
import { index as camerasIndex } from '@/routes/cameras';
import { index as eventsIndex } from '@/routes/events';
import { index as healthIndex } from '@/routes/health';
import { index as liveIndex } from '@/routes/live';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { unreadAlerts, isAdmin } = usePage().props;

    const mainNavItems: NavItem[] = [
        {
            title: 'Tableau de bord',
            href: dashboard(),
            icon: LayoutGrid,
        },
        {
            title: 'Direct',
            href: liveIndex(),
            icon: Video,
        },
        {
            title: 'Événements',
            href: eventsIndex(),
            icon: BellRing,
            badge: unreadAlerts,
        },
        ...(isAdmin
            ? [
                  { title: 'Caméras', href: camerasIndex(), icon: Cctv },
                  { title: 'Santé', href: healthIndex(), icon: Activity },
              ]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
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
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
