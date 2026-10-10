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
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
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

const { t } = useI18n();

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: t('nav.dashboard'),
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: t('nav.invoice'),
        href: '/invoices',
        icon: ShoppingCart,
    },
    {
        title: t('nav.customers'),
        href: '/customers',
        icon: Users,
    },
    {
        title: t('nav.orderNotes'),
        href: '/order-notes',
        icon: NotebookPen,
    },
    {
        title: t('nav.products'),
        href: '/products',
        icon: Package,
    },
    {
        title: t('nav.wholesaleProducts'),
        href: '/wholesale-products',
        icon: PackageCheck,
    },
    {
        title: t('nav.purchaseImports'),
        href: '/purchase-imports',
        icon: PackageSearch,
    },
    {
        title: t('nav.suppliers'),
        href: '/suppliers',
        icon: Truck,
    },
    {
        title: t('nav.expenses'),
        href: '/expenses',
        icon: Receipt,
    },
    {
        title: t('nav.assets'),
        href: '/assets',
        icon: Archive,
    },
    {
        title: t('nav.cashAccounts'),
        href: '/cash-accounts',
        icon: Wallet,
    },

    {
        title: t('nav.businessSettings'),
        href: '/business-settings/whatsapp',
        icon: Settings,
    },
]);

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
