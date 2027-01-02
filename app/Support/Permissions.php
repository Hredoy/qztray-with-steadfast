<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Day 81: every permission the app checks, grouped for the role editor. A permission must be listed here to be
 * assignable; sync() makes sure each one has a row, so a fresh install shows the full list. '*' (super admin) is
 * not listed: it is held by the super_admin role only and cannot be edited.
 */
class Permissions
{
    /** group => [permission => English label] */
    public const CATALOGUE = [
        'sales' => ['pos.use' => 'Use the point of sale and open / close a register', 'web_orders.manage' => 'Verify, approve and reject online store orders'],
        'catalog' => ['catalog.manage' => 'Add, change and delete categories, brands, units, taxes and product photos or video', 'prices.view' => 'See price lists and price history', 'prices.edit' => 'Change prices (also lets a sale override a price)'],
        'customers' => ['customers.merge' => 'Merge duplicate customers', 'loyalty.adjust' => 'Adjust a customer’s loyalty points by hand'],
        'reports' => ['reports.view' => 'Open sales, purchase, inventory, customer and courier reports and the dashboard figures', 'reports.profit' => 'See profit, cost, cash and P&L figures'],
        'finance' => ['finance.manage' => 'Cash accounts, expenses, opening balances, receivables and reminders'],
        'inbox' => ['inbox.use' => 'Read and reply to customer messages'],
        'marketing' => ['campaigns.manage' => 'Send offer notifications to shoppers'],
        'inventory' => ['inventory.manage' => 'Count stock, apply stock-count adjustments and transfer stock'],
        'settings' => ['settings.manage' => 'Change business settings (tax, loyalty, pre-orders, discount limits, WhatsApp, courier integrations)'],
        'hr' => ['payroll.manage' => 'Manage employees, salaries, bonuses and payroll'],
        'access' => ['roles.manage' => 'Manage users, roles, departments and permissions'],
    ];

    /** @return list<string> */
    public static function names(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::CATALOGUE)));
    }

    public static function label(string $name): string
    {
        foreach (self::CATALOGUE as $perms) {
            if (isset($perms[$name])) {
                return $perms[$name];
            }
        }

        return $name;
    }

    /** Makes sure every catalogue permission exists as a row (idempotent). */
    public static function sync(): void
    {
        $now = now();
        foreach (self::names() as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
