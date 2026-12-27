<?php

/*
 | Navigation / module feature flags (spec section 10). Every flag defaults to
 | false and is overridable via env FEATURE_<NAME> (dots become underscores,
 | e.g. FEATURE_SALES_QUOTATIONS=true).
 */
$flag = fn (string $name): bool => filter_var(env('FEATURE_'.$name, false), FILTER_VALIDATE_BOOLEAN);

return [
    'catalog' => $flag('CATALOG'),
    'purchasing' => $flag('PURCHASING'),
    'inventory' => $flag('INVENTORY'),
    // Day 45: block sales that exceed available stock. Off = oversell is allowed but logged ('oversold' event). (Flat key: 'inventory' is already a menu bool.)
    'inventory_enforce' => $flag('INVENTORY_ENFORCE'),
    'finance' => $flag('FINANCE'),
    // Pages that already exist in Phase 1 (the group flags above also gate pages not built yet).
    'stock_overview' => $flag('STOCK_OVERVIEW'),
    'stock_movements' => $flag('STOCK_MOVEMENTS'),
    'stock_count' => $flag('STOCK_COUNT'),
    'opening_balances' => $flag('OPENING_BALANCES'),
    'reports' => $flag('REPORTS'),

    // Public online store. Off = '/' stays the welcome page and shop URLs are 404.
    'storefront' => $flag('STOREFRONT'),
    // Cart and checkout. Separate so the shop can be browsed before staff can verify web orders.
    'storefront_checkout' => $flag('STOREFRONT_CHECKOUT'),

    // Day 57: master switch for the pre-order path (sale_type=preorder). Off = pre-orders are refused.
    'preorder_enabled' => $flag('PREORDER_ENABLED'),

    'sales' => [
        'quotations' => $flag('SALES_QUOTATIONS'),
        'pos' => $flag('SALES_POS'),
        'preorders' => $flag('SALES_PREORDERS'),
        'fulfillment' => $flag('SALES_FULFILLMENT'),
        'returns' => $flag('SALES_RETURNS'),
        // Day 56: Wholesale Products is retired: menu hidden, writes refused (GET stays readable). Owner flips it.
        'wholesale_deprecated' => $flag('SALES_WHOLESALE_DEPRECATED'),
    ],

    'customers' => [
        'groups' => $flag('CUSTOMERS_GROUPS'),
        'loyalty' => $flag('CUSTOMERS_LOYALTY'),
        'receivables' => $flag('CUSTOMERS_RECEIVABLES'),
    ],

    'settings' => [
        'tax' => $flag('SETTINGS_TAX'),
        'loyalty' => $flag('SETTINGS_LOYALTY'),
        'preorder' => $flag('SETTINGS_PREORDER'),
        'discount_limits' => $flag('SETTINGS_DISCOUNT_LIMITS'),
        'numbering' => $flag('SETTINGS_NUMBERING'),
        'warehouses' => $flag('SETTINGS_WAREHOUSES'),
        'roles' => $flag('SETTINGS_ROLES'),
    ],
];
