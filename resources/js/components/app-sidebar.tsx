import { Link } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    FileBarChart2,
    FolderGit2,
    LayoutGrid,
    MessageCircle,
    MessageSquareText,
    Package,
    Percent,
    ReceiptText,
    RotateCcw,
    Tag,
    Ticket,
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
import { dashboard } from '@/routes/admin';
import { index as categoriesIndex } from '@/routes/admin/categories';
import { index as adminChatIndex } from '@/routes/admin/chat';
import { edit as editOfficeSettings } from '@/routes/admin/office-settings';
import { index as ordersIndex } from '@/routes/admin/orders';
import { index as productsIndex } from '@/routes/admin/products';
import { index as reportsIndex } from '@/routes/admin/reports';
import { index as returnsIndex } from '@/routes/admin/returns';
import { index as reviewsIndex } from '@/routes/admin/reviews';
import { index as scheduledDiscountsIndex } from '@/routes/admin/scheduled-discounts';
import { index as vouchersIndex } from '@/routes/admin/vouchers';
import type { NavGroup, NavItem } from '@/types';

const navGroups: NavGroup[] = [
    {
        label: 'Operasional',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: 'Transaksi',
                href: ordersIndex(),
                icon: ReceiptText,
            },
            {
                title: 'Chat Pelanggan',
                href: adminChatIndex(),
                icon: MessageCircle,
            },
            {
                title: 'Retur',
                href: returnsIndex(),
                icon: RotateCcw,
            },
        ],
    },
    {
        label: 'Katalog & Promosi',
        items: [
            {
                title: 'Produk',
                href: productsIndex(),
                icon: Package,
            },
            {
                title: 'Kategori',
                href: categoriesIndex(),
                icon: Tag,
            },
            {
                title: 'Diskon Terjadwal',
                href: scheduledDiscountsIndex(),
                icon: Percent,
            },
            {
                title: 'Voucher',
                href: vouchersIndex(),
                icon: Ticket,
            },
        ],
    },
    {
        label: 'Laporan',
        items: [
            {
                title: 'Ulasan',
                href: reviewsIndex(),
                icon: MessageSquareText,
            },
            {
                title: 'Laporan',
                href: reportsIndex(),
                icon: FileBarChart2,
            },
        ],
    },
    {
        label: 'Pengaturan',
        items: [
            {
                title: 'Pengaturan Gerai',
                href: editOfficeSettings(),
                icon: Building2,
            },
        ],
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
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

            <SidebarContent className="gap-2">
                {navGroups.map((group) => (
                    <NavMain
                        key={group.label}
                        label={group.label}
                        items={group.items}
                    />
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
