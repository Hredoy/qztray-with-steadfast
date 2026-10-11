<?php

namespace App\Services\Reports\Profit;

use Illuminate\Support\Collection;

class ProfitByOrder extends ProfitReport
{
    public static function key(): string
    {
        return 'profit.by_order';
    }

    public function title(): string
    {
        return 'Profit by order';
    }

    public function columns(): array
    {
        return array_merge([
            ['key' => 'invoice', 'label' => 'Invoice', 'type' => 'text'],
            ['key' => 'day', 'label' => 'Day', 'type' => 'date'],
            ['key' => 'customer', 'label' => 'Customer', 'type' => 'text'],
        ], $this->moneyColumns());
    }

    protected function rows(array $f): Collection
    {
        return $this->lines($f)
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('invoices.invoice_id', 'like', "%{$s}%")->orWhere('invoices.name', 'like', "%{$s}%")->orWhere('invoices.phone', 'like', "%{$s}%")))
            ->selectRaw('invoices.id as iid, MAX(invoices.invoice_id) as invoice, MAX(invoices.created_at) as at, MAX(invoices.name) as customer, '.$this->sums())
            ->groupBy('invoices.id')->orderByDesc('at')->get()
            ->map(fn ($r) => ['invoice' => $r->invoice, 'day' => substr((string) $r->at, 0, 10), 'customer' => $r->customer] + $this->money($r));
    }
}
