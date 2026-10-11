<?php

namespace App\Services\Reports\Preorder;

use App\Models\Invoice;
use App\Services\Reports\ReportQuery;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Support\Collection;

/** Every pre-order still open, oldest first, with the deposit we hold and the balance still to collect. Deposits are a liability, not revenue. */
class OpenPreorders extends ReportQuery
{
    public static function key(): string
    {
        return 'preorder.open';
    }

    public function title(): string
    {
        return 'Open pre-orders';
    }

    public function group(): string
    {
        return 'preorder';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [['name' => 'status', 'type' => 'select', 'options' => InvoiceFulfillment::PREORDER_STATES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'invoice', 'label' => 'Invoice', 'type' => 'text'],
            ['key' => 'customer', 'label' => 'Customer', 'type' => 'text'],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'ordered', 'label' => 'Ordered', 'type' => 'date'],
            ['key' => 'age', 'label' => 'Age (days)', 'type' => 'number'],
            ['key' => 'total', 'label' => 'Order total', 'type' => 'money', 'sum' => true],
            ['key' => 'deposit', 'label' => 'Deposit held', 'type' => 'money', 'sum' => true],
            ['key' => 'balance', 'label' => 'Balance due', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        return Invoice::query()->where('sale_type', 'preorder')->whereIn('fulfillment_status', InvoiceFulfillment::PREORDER_STATES)
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('fulfillment_status', $s))
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('invoice_id', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderBy('id')->get()
            ->map(fn (Invoice $i) => [
                'invoice' => $i->invoice_id, 'customer' => $i->name, 'phone' => $i->phone, 'status' => $i->fulfillment_status, 'ordered' => $i->created_at->toDateString(),
                'age' => (int) $i->created_at->startOfDay()->diffInDays(now(), true), 'total' => round((float) $i->grand_total, 2), 'deposit' => round((float) $i->paid_amount, 2), 'balance' => round((float) $i->due_amount, 2),
            ]);
    }
}
