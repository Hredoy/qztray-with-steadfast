import {
    BarChart3,
    Bell,
    Boxes,
    Landmark,
    LayoutGrid,
    PackageSearch,
    Settings,
    ShoppingBag,
    ShoppingCart,
    Users,
    Wallet,
} from 'lucide-vue-next';
import { dashboard } from '@/routes';
import type { NavGroupDef } from '@/types';

/**
 * Sidebar navigation as data (spec section 10).
 *
 * One grouped menu. Items without a flag are the long-standing pages and are always visible; flagged items
 * (config/features.php) appear when their module is switched on. A group with no visible items is not rendered.
 * Flagged hrefs are the planned routes: do not enable a flag before its route
 * ships.
 */
export const navGroups: NavGroupDef[] = [
    {
        id: 'platform',
        labelKey: 'nav.platform',
        items: [
            { labelKey: 'nav.dashboard', href: dashboard().url, icon: LayoutGrid },
            { labelKey: 'nav.items.notifications', href: '/notifications', icon: Bell },
        ],
    },
    {
        id: 'sales',
        labelKey: 'nav.groups.sales',
        icon: ShoppingCart,
        collapsible: true,
        items: [
            { labelKey: 'nav.invoice', href: '/invoices' },
            { labelKey: 'nav.items.pos', href: '/pos', flag: 'sales.pos' },
            { labelKey: 'nav.items.saleQuotations', href: '/sale-quotations', flag: 'sales.quotations' },
            // Order Notes is the old name for quotations: it disappears once Sale Quotations is on.
            { labelKey: 'nav.orderNotes', href: '/order-notes', hideWhenFlag: 'sales.quotations' },
            { labelKey: 'nav.items.preorders', href: '/preorders', flag: 'sales.preorders' },
            { labelKey: 'nav.items.webOrders', href: '/web-orders', flag: 'webOrders' },
            { labelKey: 'nav.items.saleReturns', href: '/sale-returns', flag: 'sales.returns' },
        ],
    },
    {
        id: 'customers',
        labelKey: 'nav.groups.customers',
        icon: Users,
        collapsible: true,
        items: [
            { labelKey: 'nav.customers', href: '/customers' },
            { labelKey: 'nav.items.inbox', href: '/inbox', flag: 'inbox' },
            { labelKey: 'nav.items.segments', href: '/customers/segments' },
            { labelKey: 'nav.items.customerGroups', href: '/customer-groups', flag: 'customers.groups' },
            { labelKey: 'nav.items.payments', href: '/payments' },
            { labelKey: 'nav.items.receivables', href: '/receivables', flag: 'customers.receivables' },
            { labelKey: 'nav.items.loyalty', href: '/loyalty', flag: 'customers.loyalty' },
            { labelKey: 'nav.items.campaigns', href: '/campaigns', flag: 'campaigns' },
        ],
    },
    {
        id: 'catalog',
        labelKey: 'nav.groups.catalog',
        icon: ShoppingBag,
        collapsible: true,
        items: [
            { labelKey: 'nav.products', href: '/products' },
            // Wholesale Products is retired (it never had a row); it hides once the owner flips sales.wholesale_deprecated.
            { labelKey: 'nav.wholesaleProducts', href: '/wholesale-products', hideWhenFlag: 'sales.wholesale_deprecated' },
            { labelKey: 'nav.items.categories', href: '/categories', flag: 'catalog' },
            { labelKey: 'nav.items.collections', href: '/collections', flag: 'catalog' },
            { labelKey: 'nav.items.brands', href: '/brands', flag: 'catalog' },
            { labelKey: 'nav.items.units', href: '/units', flag: 'catalog' },
            { labelKey: 'nav.items.priceLists', href: '/prices', flag: 'catalog' },
            { labelKey: 'nav.items.promotions', href: '/promotions', flag: 'catalog' },
            { labelKey: 'nav.items.productImport', href: '/products/import', flag: 'catalog' },
        ],
    },
    {
        id: 'purchasing',
        labelKey: 'nav.groups.purchasing',
        icon: PackageSearch,
        collapsible: true,
        items: [
            { labelKey: 'nav.purchaseImports', href: '/purchase-imports' },
            { labelKey: 'nav.items.purchaseReturns', href: '/purchase-returns', flag: 'purchasing' },
            { labelKey: 'nav.items.purchaseQuotations', href: '/purchase-quotations', flag: 'purchasing' },
            { labelKey: 'nav.items.demandPool', href: '/demand-pool', flag: 'purchasing' },
            { labelKey: 'nav.suppliers', href: '/suppliers' },
        ],
    },
    {
        id: 'inventory',
        labelKey: 'nav.groups.inventory',
        icon: Boxes,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.stockOverview', href: '/inventory', flag: 'stock_overview' },
            { labelKey: 'nav.items.movements', href: '/inventory/movements', flag: 'stock_movements' },
            { labelKey: 'nav.items.stockCount', href: '/inventory/stock-count', flag: 'stock_count' },
            { labelKey: 'nav.items.stockTransfer', href: '/inventory/transfers', flag: 'stock_count' },
            { labelKey: 'nav.items.alerts', href: '/inventory/alerts', flag: 'inventory' },
        ],
    },
    {
        id: 'finance',
        labelKey: 'nav.groups.finance',
        icon: Landmark,
        collapsible: true,
        items: [
            { labelKey: 'nav.cashAccounts', href: '/cash-accounts' },
            { labelKey: 'nav.funders', href: '/funders' },
            { labelKey: 'nav.expenses', href: '/expenses' },
            { labelKey: 'nav.assets', href: '/assets' },
            { labelKey: 'nav.items.openingBalances', href: '/finance/opening-balances', flag: 'opening_balances' },
        ],
    },
    {
        id: 'hr',
        labelKey: 'nav.groups.hr',
        icon: Wallet,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.mySalary', href: '/my-salary' },
            { labelKey: 'nav.items.payroll', href: '/hr/payroll', flag: 'payroll' },
            { labelKey: 'nav.items.employees', href: '/hr/employees', flag: 'payroll' },
            { labelKey: 'nav.items.workReport', href: '/hr/report', flag: 'payroll' },
        ],
    },
    {
        id: 'reports',
        labelKey: 'nav.groups.reports',
        icon: BarChart3,
        collapsible: true,
        items: [{ labelKey: 'nav.items.reports', href: '/reports', flag: 'reports' }],
    },
    {
        id: 'settings',
        labelKey: 'nav.groups.settings',
        icon: Settings,
        collapsible: true,
        items: [
            { labelKey: 'nav.businessSettings', href: '/business-settings/whatsapp' },
            { labelKey: 'nav.items.tax', href: '/settings/tax', flag: 'settings.tax' },
            { labelKey: 'nav.items.loyaltyManagement', href: '/settings/loyalty', flag: 'settings.loyalty' },
            { labelKey: 'nav.items.preorderPolicy', href: '/settings/preorder', flag: 'settings.preorder' },
            { labelKey: 'nav.items.onlineStore', href: '/settings/storefront', flag: 'storefront' },
            { labelKey: 'nav.items.shopEditor', href: '/settings/shop-editor', flag: 'storefront' },
            { labelKey: 'nav.items.discountLimits', href: '/settings/discount-limits', flag: 'settings.discount_limits' },
            { labelKey: 'nav.items.roles', href: '/settings/access', flag: 'settings.roles' },
        ],
    },
];

/** Groups reduced to the items whose flag is on; empty groups are dropped. */
export function visibleNavGroups(
    flags: Record<string, boolean> | undefined,
): NavGroupDef[] {
    return navGroups
        .map((g) => ({
            ...g,
            items: g.items.filter((i) => (!i.flag || flags?.[i.flag] === true) && !(i.hideWhenFlag && flags?.[i.hideWhenFlag] === true)),
        }))
        .filter((g) => g.items.length > 0);
}
