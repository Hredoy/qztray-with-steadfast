<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;

/**
 * Day 81: lists every web route and whether a permission check stands in front of it (a `can:` middleware, or a
 * Gate::authorize / ->can(...) call inside the controller method). Routes that touch money, settings or access and have
 * no check are flagged, so a missing guard is a visible line in a report instead of a surprise.
 */
class AuditGates extends Command
{
    protected $signature = 'erp:audit-gates {--all : List guarded and everyday routes too} {--fail : Exit with 1 when a sensitive route has no permission check}';

    protected $description = 'Report which sensitive routes have no permission check.';

    /** URI prefixes (after the leading slash) that deserve a permission. */
    private const SENSITIVE = [
        'settings/tax', 'settings/loyalty', 'settings/preorder', 'settings/discount-limits', 'settings/access', 'business-settings', 'reports', 'pos', 'customers/merge', 'customers/{customer}/loyalty',
        'prices', 'cash-accounts', 'expenses', 'capital', 'finance', 'receivables', 'purchase-payments', 'stock-count', 'inventory',
    ];

    public function handle(): int
    {
        $rows = [];
        $flagged = 0;
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            $uri = $route->uri();
            if (str_starts_with($uri, 'api/') || str_starts_with($uri, '_') || in_array($uri, ['up', 'sanctum/csrf-cookie'], true) || str_starts_with($uri, 'storage')) {
                continue;
            }
            $guard = $this->guard($route);
            $sensitive = $this->sensitive($uri);
            $bad = $sensitive && $guard === null;
            $bad && $flagged++;
            if ($this->option('all') || $bad) {
                $rows[] = [implode('|', array_diff($route->methods(), ['HEAD'])), '/'.$uri, $guard ?? '—', $bad ? 'NO CHECK' : ($sensitive ? 'ok' : '')];
            }
        }
        usort($rows, fn ($a, $b) => [$b[3], $a[1]] <=> [$a[3], $b[1]]);
        $this->table(['Method', 'URI', 'Permission', ''], $rows);
        $this->line($flagged ? "{$flagged} sensitive route(s) have no permission check." : 'Every sensitive route has a permission check.');

        return $flagged && $this->option('fail') ? self::FAILURE : self::SUCCESS;
    }

    private function sensitive(string $uri): bool
    {
        foreach (self::SENSITIVE as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix.'/') || str_starts_with($uri, $prefix.'?')) {
                return true;
            }
        }

        return false;
    }

    /** The permission name guarding the route, or null. */
    private function guard(LaravelRoute $route): ?string
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'can:')) {
                return substr($m, 4);
            }
        }
        $action = $route->getActionName();
        if (! str_contains($action, '@')) {
            return null;
        }
        [$class, $method] = explode('@', $action);
        if (! class_exists($class) || ! method_exists($class, $method)) {
            return null;
        }
        $ref = new ReflectionMethod($class, $method);
        $src = implode('', array_slice(file($ref->getFileName()), $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));
        // A method that picks its permission at run time says so in its docblock: @gate per-report
        if (preg_match('/@gate\s+([\w.\-]+)/', (string) $ref->getDocComment(), $m)) {
            return $m[1];
        }
        // A method that picks its permission at run time says so in its docblock: @gate per-report
        if (preg_match('/@gate\s+([\w.\-]+)/', (string) $ref->getDocComment(), $m)) {
            return $m[1];
        }
        if (preg_match('/Gate::(?:authorize|allows)\(\s*[\'"]([\w.]+)[\'"]/', $src, $m) || preg_match('/->can\(\s*[\'"]([\w.]+)[\'"]/', $src, $m)) {
            return $m[1];
        }

        return null;
    }
}
