<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Archive,
    LayoutGrid,
    NotebookPen,
    Package,
    PackageCheck,
    PackageSearch,
    Receipt,
    Settings,
    ShoppingCart,
    Truck,
    Users,
    Wallet,
} from 'lucide-vue-next';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';
import AppLogo from './AppLogo.vue';
import { dashboard } from '@/routes';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Invoice',
        href: '/invoices',
        icon: ShoppingCart,
    },
    {
        title: 'Customers',
        href: '/customers',
        icon: Users,
    },
    {
        title: 'Order Notes',
        href: '/order-notes',
        icon: NotebookPen,
    },
    {
        title: 'Products',
        href: '/products',
        icon: Package,
    },
    {
        title: 'Wholesale Products',
        href: '/wholesale-products',
        icon: PackageCheck,
    },
    {
        title: 'Purchase Imports',
        href: '/purchase-imports',
        icon: PackageSearch,
    },
    {
        title: 'Suppliers',
        href: '/suppliers',
        icon: Truck,
    },
    {
        title: 'Expenses',
        href: '/expenses',
        icon: Receipt,
    },
    {
        title: 'Assets',
        href: '/assets',
        icon: Archive,
    },
    {
        title: 'Cash Accounts',
        href: '/cash-accounts',
        icon: Wallet,
    },

    {
        title: 'Business Settings',
        href: '/business-settings/whatsapp',
        icon: Settings,
    },
];

const footerNavItems: NavItem[] = [
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
