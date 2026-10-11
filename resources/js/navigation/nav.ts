import {
    Archive,
    BarChart3,
    Boxes,
    Landmark,
    LayoutGrid,
    NotebookPen,
    Package,
    PackageCheck,
    PackageSearch,
    Receipt,
    Settings,
    ShoppingBag,
    ShoppingCart,
    Truck,
    Users,
    Wallet,
} from 'lucide-vue-next';
import { dashboard } from '@/routes';
import type { NavGroupDef } from '@/types';

/**
 * Sidebar navigation as data (spec section 10).
 *
 * The "platform" group holds the pre-existing items; they are always visible.
 * Every other group only contains items gated by a feature flag
 * (config/features.php); a group with no visible items is not rendered.
 * Flagged hrefs are the planned routes: do not enable a flag before its route
 * ships.
 */
export const navGroups: NavGroupDef[] = [
    {
        id: 'platform',
        labelKey: 'nav.platform',
        items: [
            { labelKey: 'nav.dashboard', href: dashboard().url, icon: LayoutGrid },
            { labelKey: 'nav.invoice', href: '/invoices', icon: ShoppingCart },
            { labelKey: 'nav.customers', href: '/customers', icon: Users },
            { labelKey: 'nav.orderNotes', href: '/order-notes', icon: NotebookPen, hideWhenFlag: 'sales.quotations' },
            { labelKey: 'nav.products', href: '/products', icon: Package },
            { labelKey: 'nav.wholesaleProducts', href: '/wholesale-products', icon: PackageCheck, hideWhenFlag: 'sales.wholesale_deprecated' },
            { labelKey: 'nav.purchaseImports', href: '/purchase-imports', icon: PackageSearch },
            { labelKey: 'nav.suppliers', href: '/suppliers', icon: Truck },
            { labelKey: 'nav.expenses', href: '/expenses', icon: Receipt },
            { labelKey: 'nav.assets', href: '/assets', icon: Archive },
            { labelKey: 'nav.cashAccounts', href: '/cash-accounts', icon: Wallet },
            { labelKey: 'nav.businessSettings', href: '/business-settings/whatsapp', icon: Settings },
        ],
    },
    {
        id: 'sales',
        labelKey: 'nav.groups.sales',
        icon: ShoppingCart,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.pos', href: '/pos', flag: 'sales.pos' },
            { labelKey: 'nav.items.saleQuotations', href: '/sale-quotations', flag: 'sales.quotations' },
            { labelKey: 'nav.items.preorders', href: '/preorders', flag: 'sales.preorders' },
            { labelKey: 'nav.items.fulfillment', href: '/fulfillment', flag: 'sales.fulfillment' },
            { labelKey: 'nav.items.saleReturns', href: '/sale-returns', flag: 'sales.returns' },
        ],
    },
    {
        id: 'customers',
        labelKey: 'nav.groups.customers',
        icon: Users,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.customerGroups', href: '/customer-groups', flag: 'customers.groups' },
            { labelKey: 'nav.items.receivables', href: '/receivables', flag: 'customers.receivables' },
            { labelKey: 'nav.items.loyalty', href: '/loyalty', flag: 'customers.loyalty' },
        ],
    },
    {
        id: 'catalog',
        labelKey: 'nav.groups.catalog',
        icon: ShoppingBag,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.categories', href: '/categories', flag: 'catalog' },
            { labelKey: 'nav.items.collections', href: '/collections', flag: 'catalog' },
            { labelKey: 'nav.items.brands', href: '/brands', flag: 'catalog' },
            { labelKey: 'nav.items.units', href: '/units', flag: 'catalog' },
            { labelKey: 'nav.items.priceLists', href: '/prices', flag: 'catalog' },
            { labelKey: 'nav.items.promotions', href: '/promotions', flag: 'catalog' },
            { labelKey: 'nav.items.barcodeLabels', href: '/barcode-labels', flag: 'catalog' },
            { labelKey: 'nav.items.productImport', href: '/products/import', flag: 'catalog' },
        ],
    },
    {
        id: 'purchasing',
        labelKey: 'nav.groups.purchasing',
        icon: PackageSearch,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.purchases', href: '/purchases', flag: 'purchasing' },
            { labelKey: 'nav.items.purchaseReturns', href: '/purchase-returns', flag: 'purchasing' },
            { labelKey: 'nav.items.purchaseQuotations', href: '/purchase-quotations', flag: 'purchasing' },
            { labelKey: 'nav.items.demandPool', href: '/demand-pool', flag: 'purchasing' },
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
            { labelKey: 'nav.items.alerts', href: '/inventory/alerts', flag: 'inventory' },
        ],
    },
    {
        id: 'finance',
        labelKey: 'nav.groups.finance',
        icon: Landmark,
        collapsible: true,
        items: [
            { labelKey: 'nav.items.capital', href: '/capital', flag: 'finance' },
            { labelKey: 'nav.items.openingBalances', href: '/finance/opening-balances', flag: 'opening_balances' },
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
            { labelKey: 'nav.items.tax', href: '/settings/tax', flag: 'settings.tax' },
            { labelKey: 'nav.items.loyaltyManagement', href: '/settings/loyalty', flag: 'settings.loyalty' },
            { labelKey: 'nav.items.preorderPolicy', href: '/settings/preorder', flag: 'settings.preorder' },
            { labelKey: 'nav.items.discountLimits', href: '/settings/discount-limits', flag: 'settings.discount_limits' },
            { labelKey: 'nav.items.numbering', href: '/settings/numbering', flag: 'settings.numbering' },
            { labelKey: 'nav.items.warehouses', href: '/settings/warehouses', flag: 'settings.warehouses' },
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
