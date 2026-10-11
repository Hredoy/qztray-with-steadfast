import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

export type BreadcrumbItem = {
    title: string;
    href?: string;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

export type NavEntry = {
    labelKey: string;
    href: string;
    /** Feature flag key (dot notation) required for the item to show. */
    flag?: string;
    /** Item is hidden when this flag is on (e.g. Order Notes once Sale Quotations replaces it). */
    hideWhenFlag?: string;
    permission?: string;
    icon?: LucideIcon;
};

export type NavGroupDef = {
    id: string;
    labelKey: string;
    icon?: LucideIcon;
    /** Existing always-visible items live in a non-collapsible group. */
    collapsible?: boolean;
    items: NavEntry[];
};
