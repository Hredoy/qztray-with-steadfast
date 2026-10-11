<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Customers\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class LoyaltyController extends Controller
{
    /** Members: customers with points, biggest balance first. */
    public function index(Request $request, LoyaltyService $loyalty)
    {
        $q = $request->string('q')->toString();
        $rows = Customer::query()
            ->when($q, fn ($c) => $c->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->where(fn ($c) => $c->where('loyalty_points', '!=', 0)->orWhereHas('loyaltyEntries'))
            ->orderByDesc('loyalty_points')->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (Customer $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'points' => (int) $c->loyalty_points,
                'spent' => (float) $c->total_spent, 'tier' => $loyalty->tierFor((float) $c->total_spent)['name'] ?? null]);

        return Inertia::render('loyalty/Index', ['rows' => $rows, 'filters' => ['q' => $q], 'enabled' => LoyaltyService::enabled(), 'settings' => LoyaltyService::settings()]);
    }

    public function adjust(Request $request, Customer $customer, LoyaltyService $loyalty)
    {
        Gate::authorize('loyalty.adjust');
        $d = $request->validate(['points' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'], 'note' => ['required', 'string', 'max:255']]);
        $loyalty->adjust($customer, (int) $d['points'], $d['note']);

        return back()->with('success', 'Points adjusted.');
    }
}
