<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->string('q')->toString();

        $dueOnly = $request->boolean('due');

        $query = Customer::query()
            ->when($q, function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%");
                });
            })
            ->when($dueOnly, fn ($query) => $query->whereHas('invoices', fn ($i) => $i->owing()));
        $totalDue = (float) \App\Models\Invoice::owing()->whereIn('customer_id', (clone $query)->select('id'))->sum('due_amount');

        $customers = $query
            ->with(['addresses', 'group:id,name'])
            ->withSum(['invoices as due' => fn ($i) => $i->owing()], 'due_amount')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('customers/Index', [
            'customers' => $customers,
            'filters' => ['q' => $q, 'due' => $dueOnly],
            'totalDue' => $totalDue,
            'duplicateGroups' => auth()->user()?->can('customers.merge') ? app(\App\Services\Customers\CustomerMerge::class)->duplicates()->count() : 0,
        ]);
    }

    /** Day 69: customers sharing a phone number. */
    public function duplicates(\App\Services\Customers\CustomerMerge $merge)
    {
        return Inertia::render('customers/Duplicates', [
            'groups' => $merge->duplicates()->map(fn ($g) => $g->map(fn ($c) => $c->only(['id', 'code', 'name', 'phone', 'orders_count', 'total_spent', 'last_order_at']))->values())->values(),
        ]);
    }

    public function merge(Request $request, \App\Services\Customers\CustomerMerge $merge)
    {
        \Illuminate\Support\Facades\Gate::authorize('customers.merge');
        $d = $request->validate(['keep_id' => ['required', 'integer', 'exists:customers,id'], 'drop_id' => ['required', 'integer', 'exists:customers,id', 'different:keep_id']]);
        $kept = $merge->merge(Customer::findOrFail($d['keep_id']), Customer::findOrFail($d['drop_id']));

        return redirect()->route('customers.duplicates')->with('success', "Merged into {$kept->name} ({$kept->code}).");
    }

    public function create()
    {
        return Inertia::render('customers/Create', ['groups' => $this->groups()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'customer_group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'type' => ['nullable', Rule::in(Customer::TYPES)],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'addresses' => ['required', 'array', 'min:1'],
            'addresses.*.address' => ['required', 'string', 'max:255'],
        ]);

        $customer = DB::transaction(function () use ($data) {
            $customer = Customer::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'customer_group_id' => $data['customer_group_id'] ?? null,
                'type' => $data['type'] ?? 'retail',
                'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['addresses'] as $address) {
                $customer->addresses()->create($address);
            }

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('success', 'Customer created successfully.');
    }

    public function show(Customer $customer)
    {
        $customer->load([
            'addresses',
            'group',
            'orderNotes' => fn ($query) => $query->latest('id')->with('invoice'),
            'invoices' => fn ($query) => $query->latest('id'),
        ]);

        return Inertia::render('customers/Show', [
            'customer' => $customer,
            'can' => ['adjustLoyalty' => (bool) auth()->user()?->can('loyalty.adjust')],
            'segment' => app(\App\Services\Customers\CustomerSegments::class)->for($customer),
            'loyalty' => \App\Services\Customers\LoyaltyService::enabled() || $customer->loyalty_points != 0 ? [
                'enabled' => \App\Services\Customers\LoyaltyService::enabled(),
                'points' => (int) $customer->loyalty_points,
                'tier' => app(\App\Services\Customers\LoyaltyService::class)->tierFor((float) $customer->total_spent)['name'] ?? null,
                'value' => round($customer->loyalty_points * \App\Services\Customers\LoyaltyService::settings()['redeem_value'], 2),
                'history' => $customer->loyaltyEntries()->latest('id')->limit(30)->get(['id', 'type', 'points', 'balance_after', 'note', 'created_at']),
            ] : null,
            'orders' => $customer->invoices()->latest('id')->limit(50)->get(['id', 'invoice_id', 'sale_type', 'fulfillment_status', 'payment_status', 'grand_total', 'paid_amount', 'due_amount', 'created_at']),
            'ledger' => $customer->ledger()->latest('id')->limit(50)->get(['id', 'type', 'debit', 'credit', 'balance_after', 'note', 'created_at']),
            'returns' => \App\Models\SaleReturn::where('customer_id', $customer->id)->with('invoice:id,invoice_id')->latest('id')->limit(50)->get()
                ->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'invoice' => $r->invoice ? ['id' => $r->invoice->id, 'number' => $r->invoice->invoice_id] : null,
                    'total' => (float) $r->total, 'refund_amount' => (float) $r->refund_amount, 'refund_method' => $r->refund_method, 'created_at' => $r->created_at?->toDateTimeString()]),
            'ledgerBalance' => app(\App\Services\CustomerLedgerService::class)->balance($customer),
            'cashAccounts' => \App\Models\CashAccount::orderBy('name')->get(['id', 'name']),
            'totals' => [
                'spend' => (float) $customer->invoices()->sum('total'),
                'paid' => (float) $customer->orderNotes()->sum('paid'),
                'due' => (float) $customer->orderNotes()->sum('due'),
            ],
        ]);
    }

    public function edit(Customer $customer)
    {
        $customer->load('addresses');

        return Inertia::render('customers/Edit', [
            'customer' => $customer,
            'groups' => $this->groups(),
        ]);
    }

    private function groups()
    {
        return \App\Models\CustomerGroup::orderBy('name')->get(['id', 'name']);
    }

    public function update(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'customer_group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'type' => ['nullable', Rule::in(Customer::TYPES)],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'addresses' => ['required', 'array', 'min:1'],
            'addresses.*.address' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($customer, $data) {
            $customer->update([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'customer_group_id' => $data['customer_group_id'] ?? null,
                'type' => $data['type'] ?? $customer->type,
                'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $customer->addresses()->delete();

            foreach ($data['addresses'] as $address) {
                $customer->addresses()->create($address);
            }
        });

        return redirect()->route('customers.show', $customer)->with('success', 'Customer updated successfully.');
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Customer deleted successfully.');
    }
}
