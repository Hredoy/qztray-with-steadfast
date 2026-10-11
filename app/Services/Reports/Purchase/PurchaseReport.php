<?php

namespace App\Services\Reports\Purchase;

use App\Models\PurchaseImport;
use App\Services\Reports\ReportQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Day 74: purchases that actually brought goods in (received or partly received). Drafts, orders still on the way and
 * cancelled purchases are not spend. The date is the supplier's invoice date, falling back to the day it was entered.
 */
abstract class PurchaseReport extends ReportQuery
{
    public const COUNTED = ['received', 'partial'];

    /** The purchase's day: the supplier's invoice date, else when it was entered. DATE() works on SQLite and MySQL alike and also normalises a stored 'Y-m-d 00:00:00'. */
    public const DATE = 'COALESCE(DATE(purchase_imports.invoice_date), DATE(purchase_imports.created_at))';

    public function group(): string
    {
        return 'purchase';
    }

    /** @return Builder<PurchaseImport> */
    protected function purchases(array $f): Builder
    {
        $date = self::DATE;

        return PurchaseImport::query()->whereIn('purchase_imports.status', self::COUNTED)
            ->whereRaw("{$date} BETWEEN ? AND ?", [$f['from'], $f['to']]);
    }
}
