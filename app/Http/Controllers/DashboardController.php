<?php

namespace App\Http\Controllers;

use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Services\Preorder\PreorderStats;
use App\Support\Erp\PreorderSettings;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    private const DELIVERED_STATUSES = ['delivered', 'partial_delivered'];

    private const TERMINAL_STATUSES = ['delivered', 'partial_delivered', 'cancelled'];

    public function index(\Illuminate\Http\Request $request, \App\Services\Reports\DashboardSummaryService $summaries)
    {
        // Day 79: widgets are role-aware. Money and trend widgets need the matching report permission; operational ones do not.
        $widgets = $summaries->widgetsFor($request->user());
        $period = in_array($request->query('period'), $summaries::PERIODS, true) ? $request->query('period') : 'month';
        $today = Carbon::today();
        $startOfMonth = Carbon::now()->startOfMonth();

        $lowStockThreshold = 5;

        $recentInvoices = Invoice::query()
            ->latest('id')
            ->limit(8)
            ->get(['id', 'invoice_id', 'name', 'phone', 'total', 'cod', 'courier', 'delivery_status', 'created_at']);

        $recentBookings = Invoice::query()
            ->whereNotNull('courier')
            ->latest('delivery_status_checked_at')
            ->limit(8)
            ->get(['id', 'invoice_id', 'name', 'phone', 'courier', 'delivery_status', 'delivery_status_checked_at', 'cod', 'total']);

        $deliveryStatusBreakdown = Invoice::query()
            ->whereNotNull('delivery_status')
            ->selectRaw('delivery_status, count(*) as count')
            ->groupBy('delivery_status')
            ->orderByDesc('count')
            ->get();

        $courierCounts = Invoice::query()
            ->whereNotNull('courier')
            ->selectRaw('courier, count(*) as count')
            ->groupBy('courier')
            ->pluck('count', 'courier');

        // "Due" only counts order notes that were actually converted to an invoice
        // and whose delivery wasn't cancelled — a never-converted note or a cancelled
        // delivery never had its COD collected, so it isn't a collectible "due".
        $collectibleDueNotes = OrderNote::query()
            ->whereNotNull('invoice_id')
            ->whereHas('invoice', function ($query) {
                $query->where(function ($sub) {
                    $sub->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled');
                });
            })
            ->where('due', '>', 0);

        $defaultSalesEnd = Carbon::now()->endOfDay();
        $defaultSalesStart = Carbon::now()->subMonths(11)->startOfMonth();

        // Cancelled deliveries never generated real revenue, so every "total"/"revenue"
        // figure on the dashboard excludes them — an invoice that hasn't been booked yet
        // (delivery_status is null) still counts.
        $activeInvoices = fn () => Invoice::query()
            ->revenueRecognised()
            ->where(fn ($query) => $query->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled'));

        return Inertia::render('Dashboard', [
            'business' => [
                'totalCustomers' => Customer::count(),
                'totalInvoices' => $activeInvoices()->count(),
                'totalRevenue' => (float) $activeInvoices()->sum('total'),
                'todayInvoices' => $activeInvoices()->whereDate('created_at', $today)->count(),
                'todayRevenue' => (float) $activeInvoices()->whereDate('created_at', $today)->sum('total'),
                'monthRevenue' => (float) $activeInvoices()->where('created_at', '>=', $startOfMonth)->sum('total'),
                'totalProducts' => Product::count(),
                'totalStock' => (int) ProductVariant::sum('stock'),
                'lowStockCount' => ProductVariant::where('stock', '>', 0)->where('stock', '<=', $lowStockThreshold)->count(),
                'outOfStockCount' => ProductVariant::where('is_active', true)->where('stock', '<=', 0)->count(),
                'orderNotesTotal' => OrderNote::count(),
                'orderNotesWithDueCount' => (clone $collectibleDueNotes)->count(),
                'orderNotesDue' => (float) (clone $collectibleDueNotes)->sum('due'),
                'orderNotesPaid' => (float) OrderNote::sum('paid'),
                'pendingImports' => PurchaseImport::where('status', 'draft')->count(),
                'confirmedImports' => PurchaseImport::where('status', 'received')->count(),
                'recentInvoices' => $recentInvoices,
            ],
            'courier' => [
                'notBooked' => Invoice::whereNull('courier')->count(),
                'byCourier' => [
                    'steadfast' => (int) ($courierCounts['steadfast'] ?? 0),
                    'pathao' => (int) ($courierCounts['pathao'] ?? 0),
                    'carrybee' => (int) ($courierCounts['carrybee'] ?? 0),
                ],
                'delivered' => Invoice::whereIn('delivery_status', self::DELIVERED_STATUSES)->count(),
                'cancelled' => Invoice::where('delivery_status', 'cancelled')->count(),
                'inTransit' => Invoice::whereNotNull('courier')
                    ->where(fn ($query) => $query->whereNull('delivery_status')->orWhereNotIn('delivery_status', self::TERMINAL_STATUSES))
                    ->count(),
                'codPendingDelivery' => (float) Invoice::whereNotNull('courier')
                    ->where(fn ($query) => $query->whereNull('delivery_status')->orWhereNotIn('delivery_status', self::TERMINAL_STATUSES))
                    ->sum('cod'),
                'codCollected' => (float) Invoice::whereIn('delivery_status', self::DELIVERED_STATUSES)->sum('cod'),
                'statusBreakdown' => $deliveryStatusBreakdown,
                'recentBookings' => $recentBookings,
            ],
            'widgets' => $widgets,
            'period' => $period,
            'summary' => in_array('sales', $widgets, true) ? $summaries->forPeriod($period, in_array('profit', $widgets, true)) : null,
            'preorder' => (PreorderSettings::enabled() || Invoice::where('sale_type', 'preorder')->exists()) ? app(PreorderStats::class)->summary() : null,
            'salesGrowth' => in_array('sales', $widgets, true) ? $this->buildSalesSeries($defaultSalesStart, $defaultSalesEnd, 'monthly') : null,
            'money' => in_array('profit', $widgets, true) ? $this->buildMoneySummary($startOfMonth, Carbon::now()->endOfDay()) : null,
        ]);
    }

    /**
     * Phase 7 reporting: P&L, inventory valuation, payables aging, per-product margin,
     * and cash flow — all computed from live data.
     */
    private function buildMoneySummary(Carbon $start, Carbon $end): array
    {
        $revenue = (float) Invoice::query()
            ->revenueRecognised()
            ->where(fn ($q) => $q->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled'))
            ->whereBetween('created_at', [$start, $end])
            ->sum('total');

        $expenses = (float) Expense::whereBetween('date', [$start->toDateString(), $end->toDateString()])->sum('amount');

        $inventoryValuation = (float) ProductVariant::query()
            ->selectRaw('SUM(stock * cost_price) as value')
            ->value('value');

        $today = Carbon::today();

        $agingBuckets = ['0_30' => 0.0, '31_60' => 0.0, '60_plus' => 0.0];

        PurchaseImport::query()
            ->where('due', '>', 0)
            ->get(['due', 'invoice_date', 'created_at'])
            ->each(function ($import) use (&$agingBuckets, $today) {
                $age = ($import->invoice_date ?? $import->created_at)->diffInDays($today);
                $bucket = $age <= 30 ? '0_30' : ($age <= 60 ? '31_60' : '60_plus');
                $agingBuckets[$bucket] += (float) $import->due;
            });

        $productMargins = ProductVariant::query()
            ->with('product:id,name')
            ->where('sale_price', '>', 0)
            ->get()
            ->map(fn (ProductVariant $variant) => [
                'product' => $variant->product?->name,
                'variant' => $variant->variant_name,
                'variant_id' => $variant->id,
                'sale_price' => (float) $variant->sale_price,
                'cost_price' => (float) $variant->cost_price,
                'margin' => round((((float) $variant->sale_price - (float) $variant->cost_price) / (float) $variant->sale_price) * 100, 1),
            ])
            ->sortBy('margin')
            ->values();

        $period = $this->dateFormatSql('created_at', '%Y-%m');

        $cashFlowRows = CashLedgerEntry::query()
            ->selectRaw("{$period} as period,
                SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as cash_in,
                SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as cash_out")
            ->where('created_at', '>=', Carbon::now()->subMonths(5)->startOfMonth())
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        // Free cash = cash pool minus what investors are owed now (all-time outstanding, never a ranged figure).
        $cashBalance = (float) \App\Models\CashAccount::sum('current_balance');
        $owedToInvestors = round((float) app(\App\Services\Funding\FunderReport::class)->outstanding()->sum(fn ($owed) => max(0, (float) $owed)), 2);

        return [
            'periodStart' => $start->toDateString(),
            'periodEnd' => $end->toDateString(),
            'revenue' => $revenue,
            'expenses' => $expenses,
            'netProfit' => $revenue - $expenses,
            'inventoryValuation' => $inventoryValuation,
            'payablesAging' => [
                '0_30' => $agingBuckets['0_30'],
                '31_60' => $agingBuckets['31_60'],
                '60_plus' => $agingBuckets['60_plus'],
                'total' => array_sum($agingBuckets),
            ],
            'productMargins' => $productMargins->take(10),
            'cashAccountsBalance' => $cashBalance,
            'owed_to_investors' => $owedToInvestors,
            'free_cash' => round($cashBalance - $owedToInvestors, 2),
            'cashFlow' => $cashFlowRows,
        ];
    }

    public function salesSeries(Request $request)
    {
        $granularity = $request->query('granularity') === 'daily' ? 'daily' : 'monthly';

        $end = $request->query('end')
            ? Carbon::parse($request->query('end'))->endOfDay()
            : Carbon::now()->endOfDay();

        $start = $request->query('start')
            ? Carbon::parse($request->query('start'))->startOfDay()
            : Carbon::now()->subMonths(11)->startOfMonth();

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        // Cap the range so a daily view can't be asked to render years of bars.
        $maxSpanDays = $granularity === 'daily' ? 366 : (366 * 5);

        if ($start->diffInDays($end) > $maxSpanDays) {
            $start = $end->copy()->subDays($maxSpanDays);
        }

        return response()->json($this->buildSalesSeries($start, $end, $granularity));
    }

    /**
     * MySQL's DATE_FORMAT() isn't available on sqlite (used in tests) — translate to
     * the equivalent strftime() there. Both use the same %Y/%m/%d specifiers.
     */
    private function dateFormatSql(string $column, string $format): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "strftime('{$format}', {$column})";
        }

        return "DATE_FORMAT({$column}, '{$format}')";
    }

    private function buildSalesSeries(Carbon $start, Carbon $end, string $granularity): array
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->endOfDay();

        if ($granularity === 'daily') {
            $sqlFormat = '%Y-%m-%d';
            $labelFormat = 'M j';
            $periods = CarbonPeriod::create($start->copy()->startOfDay(), '1 day', $end->copy()->startOfDay());
            $keyFormat = 'Y-m-d';
        } else {
            $sqlFormat = '%Y-%m';
            $labelFormat = 'M Y';
            $periods = CarbonPeriod::create($start->copy()->startOfMonth(), '1 month', $end->copy()->startOfMonth());
            $keyFormat = 'Y-m';
        }

        $rows = Invoice::query()
            ->revenueRecognised()
            ->selectRaw($this->dateFormatSql('created_at', $sqlFormat).' as period, SUM(total) as total, COUNT(*) as orders')
            ->whereBetween('created_at', [$start, $end])
            ->where(fn ($query) => $query->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled'))
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        // Confirmed purchases only — a pending import hasn't been accepted as real cost
        // yet. Bucketed by the supplier's own invoice date when known, falling back to
        // when it was entered, so the chart reflects when the cost actually happened.
        $purchaseRows = PurchaseImport::query()
            ->where('status', 'received')
            ->selectRaw($this->dateFormatSql('COALESCE(invoice_date, created_at)', $sqlFormat).' as period, SUM(total_amount) as total')
            ->whereRaw('COALESCE(invoice_date, created_at) BETWEEN ? AND ?', [$start, $end])
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        $series = (new Collection($periods))->map(function (Carbon $date) use ($rows, $purchaseRows, $keyFormat, $labelFormat) {
            $key = $date->format($keyFormat);
            $row = $rows->get($key);
            $purchaseRow = $purchaseRows->get($key);

            return [
                'period' => $key,
                'label' => $date->format($labelFormat),
                'total' => (float) ($row->total ?? 0),
                'orders' => (int) ($row->orders ?? 0),
                'purchases' => (float) ($purchaseRow->total ?? 0),
            ];
        })->values();

        $totalSales = (float) $series->sum('total');
        $totalPurchases = (float) $series->sum('purchases');

        return [
            'granularity' => $granularity,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'series' => $series,
            'totalSales' => $totalSales,
            'totalOrders' => (int) $series->sum('orders'),
            'totalPurchases' => $totalPurchases,
            'totalProfit' => $totalSales - $totalPurchases,
        ];
    }
}
