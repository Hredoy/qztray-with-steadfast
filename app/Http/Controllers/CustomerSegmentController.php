<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Services\Customers\CustomerSegments;
use App\Services\Customers\DueReminders;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Day 72: smart customer lists. A segment (RFM) plus filters, with a reminder shortcut for customers who owe money. */
class CustomerSegmentController extends Controller
{
    public function __invoke(Request $request, CustomerSegments $segments, DueReminders $reminders)
    {
        $f = $request->validate([
            'segment' => ['nullable', 'in:'.implode(',', CustomerSegments::ALL)],
            'type' => ['nullable', 'in:'.implode(',', Customer::TYPES)],
            'group' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'owing' => ['nullable', 'boolean'],
            'min_spent' => ['nullable', 'numeric', 'min:0'],
            'inactive_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $query = Customer::query()->with('group:id,name')
            ->withSum(['invoices as due' => fn ($i) => $i->where('stock_state', '!=', 'legacy')->whereNotIn('fulfillment_status', ['cancelled', 'returned'])], 'due_amount')
            ->when($f['segment'] ?? null, fn ($q, $s) => $segments->scope($q, $s))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($f['group'] ?? null, fn ($q, $g) => $q->where('customer_group_id', $g))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")))
            ->when($f['min_spent'] ?? null, fn ($q, $m) => $q->where('total_spent', '>=', $m))
            ->when($f['inactive_days'] ?? null, fn ($q, $d) => $q->where(fn ($w) => $w->whereNull('last_order_at')->orWhere('last_order_at', '<', now()->subDays($d))))
            ->when(! empty($f['owing']), fn ($q) => $q->whereHas('invoices', fn ($i) => $i->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')->whereNotIn('fulfillment_status', ['cancelled', 'returned'])))
            ->orderByDesc('total_spent')->orderBy('name');

        $rows = $query->paginate(25)->withQueryString();
        $last = $reminders->lastReminded($rows->getCollection()->pluck('id')->all());

        return Inertia::render('customers/Segments', [
            'rows' => $rows->through(fn (Customer $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'type' => $c->type, 'group' => $c->group?->name,
                'orders_count' => (int) $c->orders_count, 'total_spent' => (float) $c->total_spent, 'last_order_at' => $c->last_order_at?->toDateTimeString(),
                'due' => round((float) $c->due, 2), 'segment' => $segments->for($c), 'last_reminded' => $last[$c->id] ?? null,
            ]),
            'counts' => $segments->counts(),
            'filters' => $f,
            'groups' => CustomerGroup::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
