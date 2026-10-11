<?php

namespace App\Services\Reports;

use App\Services\Reports\Courier\CourierPerformance;
use App\Services\Reports\Customer\CustomerAcquisition;
use App\Services\Reports\Customer\CustomerReceivables;
use App\Services\Reports\Customer\TopCustomers;
use App\Services\Reports\Finance\CashBook;
use App\Services\Reports\Finance\ProfitAndLoss;
use App\Services\Reports\Inventory\AbcAnalysis;
use App\Services\Reports\Inventory\DeadStock;
use App\Services\Reports\Inventory\LowStock;
use App\Services\Reports\Inventory\StockMovements;
use App\Services\Reports\Inventory\StockValuation;
use App\Services\Reports\Preorder\OpenPreorders;
use App\Services\Reports\Preorder\PreorderDemandReport;
use App\Services\Reports\Profit\ProfitByDay;
use App\Services\Reports\Profit\ProfitByOrder;
use App\Services\Reports\Profit\ProfitByProduct;
use App\Services\Reports\Purchase\PurchaseByProduct;
use App\Services\Reports\Purchase\PurchaseBySupplier;
use App\Services\Reports\Purchase\SupplierAging;
use App\Services\Reports\Sales\SalesByCustomer;
use App\Services\Reports\Sales\SalesByDay;
use App\Services\Reports\Sales\SalesByProduct;

/** Day 73: the catalogue. Add a report by adding its class here; the page, exports and permissions follow. */
class ReportRegistry
{
    /** @var list<class-string<ReportQuery>> */
    private const REPORTS = [
        SalesByDay::class,
        SalesByProduct::class,
        SalesByCustomer::class,
        ProfitByProduct::class,
        ProfitByDay::class,
        ProfitByOrder::class,
        PurchaseBySupplier::class,
        PurchaseByProduct::class,
        SupplierAging::class,
        StockValuation::class,
        LowStock::class,
        DeadStock::class,
        AbcAnalysis::class,
        StockMovements::class,
        TopCustomers::class,
        CustomerReceivables::class,
        CustomerAcquisition::class,
        CashBook::class,
        ProfitAndLoss::class,
        CourierPerformance::class,
        OpenPreorders::class,
        PreorderDemandReport::class,
    ];

    /** @return array<string, ReportQuery> keyed by report key */
    public function all(): array
    {
        $out = [];
        foreach (self::REPORTS as $class) {
            $out[$class::key()] = app($class);
        }

        return $out;
    }

    public function find(string $key): ?ReportQuery
    {
        return $this->all()[$key] ?? null;
    }

    /** Groups in display order, each with the reports the user is allowed to open. */
    public function catalogue(?\App\Models\User $user): array
    {
        $groups = [];
        foreach ($this->all() as $key => $r) {
            if ($user && ! $user->can($r->permission())) {
                continue;
            }
            $groups[$r->group()][] = ['key' => $key, 'title' => $r->title(), 'permission' => $r->permission()];
        }

        return $groups;
    }
}
