import { LanguageSwitcher } from '@/components/language-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Compass, FileQuestion, History, LayoutGrid, ShieldAlert, Sliders, Users } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const { t } = useTranslation();

    const mainNavItems: NavItem[] = [
        {
            title: t('nav.dashboard'),
            url: '/dashboard',
            icon: LayoutGrid,
        },
        {
            title: t('nav.quizzes'),
            url: '/quizzes',
            icon: FileQuestion,
        },
        {
            title: t('nav.explore'),
            url: '/explore',
            icon: Compass,
        },
        {
            title: t('nav.history'),
            url: '/history',
            icon: History,
        },
    ];

    if (auth.user?.role === 'superadmin') {
        mainNavItems.push(
            {
                title: t('nav.users'),
                url: '/admin/users',
                icon: Users,
            },
            {
                title: t('nav.moderation'),
                url: '/admin/moderation',
                icon: ShieldAlert,
            },
            {
                title: t('nav.settings'),
                url: '/admin/settings',
                icon: Sliders,
            },
        );
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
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
                <div className="px-2 pb-1">
                    <LanguageSwitcher className="h-8 w-full" />
                </div>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
