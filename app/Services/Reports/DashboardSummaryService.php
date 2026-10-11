<?php

namespace App\Services\Reports;

use App\Models\DailySummary;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Day 79: the dashboard's headline numbers, read from daily_summaries (one cheap query) for a chosen period and the
 * period before it, so every figure can show a change. Profit and cash are only included for people allowed to see them.
 *
 * Comparison window: today vs yesterday; 7d / 30d vs the same number of days just before; this month vs the same days
 * of last month; last month vs the month before it.
 */
class DashboardSummaryService
{
    public const PERIODS = ['today', '7d', '30d', 'month', 'last_month'];

    /** Dashboard widgets and the permission each needs (null = everyone signed in). */
    public const WIDGETS = [
        'sales' => 'reports.view',
        'customers' => 'reports.view',
        'inventory' => 'reports.view',
        'profit' => 'reports.profit',
        'cash' => 'reports.profit',
        'payables' => 'reports.profit',
        'preorder' => null,
        'courier' => null,
        'actions' => null,
        'recent' => null,
    ];

    /** @return list<string> the widget keys this user may see */
    public function widgetsFor(?User $user): array
    {
        return array_values(array_keys(array_filter(self::WIDGETS, fn ($perm) => $perm === null || ($user && $user->can($perm)))));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable} from, to, previous from, previous to */
    public function range(string $period, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $period = in_array($period, self::PERIODS, true) ? $period : 'month';

        return match ($period) {
            'today' => [$today, $today, $today->subDay(), $today->subDay()],
            '7d' => [$today->subDays(6), $today, $today->subDays(13), $today->subDays(7)],
            '30d' => [$today->subDays(29), $today, $today->subDays(59), $today->subDays(30)],
            'last_month' => (function () use ($today) {
                $from = $today->startOfMonth()->subMonthNoOverflow();
                $prev = $from->subMonthNoOverflow();

                return [$from, $from->endOfMonth()->startOfDay(), $prev, $prev->endOfMonth()->startOfDay()];
            })(),
            default => (function () use ($today) {      // month to date vs the same days of last month
                $from = $today->startOfMonth();
                $prev = $from->subMonthNoOverflow();
                $prevTo = $prev->addDays((int) $from->diffInDays($today, true));

                return [$from, $today, $prev, $prevTo->gt($prev->endOfMonth()) ? $prev->endOfMonth()->startOfDay() : $prevTo];
            })(),
        };
    }

    public function forPeriod(string $period, bool $withProfit, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $period = in_array($period, self::PERIODS, true) ? $period : 'month';
        [$from, $to, $pFrom, $pTo] = $this->range($period, $today);

        // The current day is still moving: rebuild it so the dashboard never shows yesterday's idea of today.
        if ($to->gte($today)) {
            app(DailySummaryService::class)->touch($today);
        }
        $cur = $this->totals($from, $to);
        $prev = $this->totals($pFrom, $pTo);

        $out = [
            'period' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'previous' => ['from' => $pFrom->toDateString(), 'to' => $pTo->toDateString()],
            'sales' => [
                'revenue' => $cur['revenue'], 'orders' => $cur['orders'], 'average' => $cur['orders'] ? round($cur['revenue'] / $cur['orders'], 2) : 0.0,
                'discounts' => $cur['discounts'], 'returns' => $cur['returns'],
                'delta' => ['revenue' => $this->delta($cur['revenue'], $prev['revenue']), 'orders' => $this->delta($cur['orders'], $prev['orders']),
                    'average' => $this->delta($cur['orders'] ? $cur['revenue'] / $cur['orders'] : 0, $prev['orders'] ? $prev['revenue'] / $prev['orders'] : 0)],
            ],
            'customers' => ['new' => $cur['new_customers'], 'delta' => $this->delta($cur['new_customers'], $prev['new_customers'])],
            'purchases' => ['total' => $cur['purchases'], 'count' => $cur['purchase_count'], 'delta' => $this->delta($cur['purchases'], $prev['purchases'])],
            'series' => DailySummary::whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date')->get(['date', 'revenue', 'orders'])
                ->map(fn ($r) => ['date' => $r->date->toDateString(), 'revenue' => (float) $r->revenue, 'orders' => (int) $r->orders])->all(),
        ];

        if ($withProfit) {
            $gross = $this->gross($cur);
            $pGross = $this->gross($prev);
            $out['profit'] = [
                'gross' => $gross, 'expenses' => $cur['expenses'], 'net' => round($gross - $cur['expenses'], 2), 'margin' => $cur['revenue'] > 0 ? round($gross / $cur['revenue'] * 100, 1) : 0.0,
                'delta' => ['gross' => $this->delta($gross, $pGross), 'net' => $this->delta($gross - $cur['expenses'], $pGross - $prev['expenses'])],
            ];
            $out['cash'] = ['in' => $cur['cash_in'], 'out' => $cur['cash_out'], 'net' => round($cur['cash_in'] - $cur['cash_out'], 2), 'delta' => ['in' => $this->delta($cur['cash_in'], $prev['cash_in']), 'out' => $this->delta($cur['cash_out'], $prev['cash_out'])]];
        }

        return $out;
    }

    /** Gross profit = revenue without tax, minus the cost of goods sold. (Delivery charges stay in: they are income.) */
    private function gross(array $t): float
    {
        return round($t['revenue'] - $t['tax'] - $t['cogs'], 2);
    }

    /** @return array<string, float|int> */
    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $r = DailySummary::whereBetween('date', [$from->toDateString(), $to->toDateString()])->selectRaw(
            'COALESCE(SUM(orders),0) as orders, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(discounts),0) as discounts, COALESCE(SUM(tax),0) as tax, COALESCE(SUM(cogs),0) as cogs, '
            .'COALESCE(SUM(purchases),0) as purchases, COALESCE(SUM(purchase_count),0) as purchase_count, COALESCE(SUM(expenses),0) as expenses, COALESCE(SUM(cash_in),0) as cash_in, '
            .'COALESCE(SUM(cash_out),0) as cash_out, COALESCE(SUM(new_customers),0) as new_customers, COALESCE(SUM(returns),0) as returns'
        )->first();

        return [
            'orders' => (int) $r->orders, 'revenue' => round((float) $r->revenue, 2), 'discounts' => round((float) $r->discounts, 2), 'tax' => round((float) $r->tax, 2), 'cogs' => round((float) $r->cogs, 2),
            'purchases' => round((float) $r->purchases, 2), 'purchase_count' => (int) $r->purchase_count, 'expenses' => round((float) $r->expenses, 2), 'cash_in' => round((float) $r->cash_in, 2),
            'cash_out' => round((float) $r->cash_out, 2), 'new_customers' => (int) $r->new_customers, 'returns' => round((float) $r->returns, 2),
        ];
    }

    /** Percentage change, null when there is nothing to compare with. */
    private function delta(float|int $cur, float|int $prev): ?float
    {
        return $prev == 0 ? null : round(($cur - $prev) / abs($prev) * 100, 1);
    }
}
