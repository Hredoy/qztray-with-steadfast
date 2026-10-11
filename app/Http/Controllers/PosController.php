<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\RegisterSession;
use App\Services\Customers\LoyaltyService;
use App\Services\Pos\PosCheckout;
use App\Services\Pos\RegisterService;
use App\Services\Sales\SaleCreator;
use App\Support\Erp\TaxSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Day 80: the point-of-sale screen and its shift / hold / checkout endpoints. */
class PosController extends Controller
{
    public function __construct(private RegisterService $registers)
    {
    }

    public function index(Request $request)
    {
        Gate::authorize('pos.use');
        $session = $this->registers->current($request->user());

        return Inertia::render('pos/Index', [
            'session' => $session ? $this->present($session) : null,
            'accounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
            'heldCount' => HeldSale::where('user_id', $request->user()->id)->count(),
            'sale' => [
                'tax' => TaxSettings::default(),
                'canEditPrice' => (bool) $request->user()->can('prices.edit'),
                'loyalty' => array_intersect_key(LoyaltyService::settings(), array_flip(['enabled', 'redeem_value', 'min_redeem_points', 'max_redeem_percent'])),
            ],
        ]);
    }

    public function open(Request $request)
    {
        Gate::authorize('pos.use');
        $d = $request->validate(['cash_account_id' => ['required', 'exists:cash_accounts,id'], 'opening_float' => ['required', 'numeric', 'min:0']]);
        $this->registers->open($request->user(), CashAccount::findOrFail($d['cash_account_id']), (float) $d['opening_float']);

        return back()->with('success', 'Register opened.');
    }

    public function close(Request $request)
    {
        Gate::authorize('pos.use');
        $d = $request->validate(['counted_cash' => ['required', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:500']]);
        $session = $this->registers->current($request->user());
        abort_if(! $session, 422, 'There is no open register.');
        $closed = $this->registers->close($session, (float) $d['counted_cash'], $d['notes'] ?? null);
        $v = (float) $closed->variance;

        return back()->with('success', $v == 0.0 ? 'Register closed. The drawer matches.' : 'Register closed. Difference: '.number_format($v, 2).'.');
    }

    /** JSON: the open shift's numbers, for the close dialog. */
    public function summary(Request $request)
    {
        Gate::authorize('pos.use');
        $session = $this->registers->current($request->user());
        abort_if(! $session, 404);

        return response()->json($this->present($session));
    }

    public function checkout(Request $request, PosCheckout $pos)
    {
        Gate::authorize('pos.use');
        $session = $this->registers->current($request->user());
        abort_if(! $session, 422, 'Open the register before selling.');
        $in = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'exists:product_variants,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'note' => ['nullable', 'string', 'max:500'],
            'cash_tendered' => ['nullable', 'numeric', 'min:0'],
        ] + SaleCreator::rules());

        $r = $pos->checkout($session, $in, (float) ($in['cash_tendered'] ?? 0));

        return response()->json([
            'invoice' => ['id' => $r['invoice']->id, 'number' => $r['invoice']->invoice_id, 'total' => (float) $r['invoice']->grand_total, 'paid' => (float) $r['invoice']->paid_amount, 'due' => (float) $r['invoice']->due_amount],
            'change' => $r['change'],
            'receipt_url' => route('invoices.print.document', [$r['invoice'], 'thermal']),
        ], 201);
    }

    public function hold(Request $request)
    {
        Gate::authorize('pos.use');
        $d = $request->validate(['cart' => ['required', 'array'], 'cart.items' => ['required', 'array', 'min:1'], 'label' => ['nullable', 'string', 'max:80'], 'total' => ['nullable', 'numeric', 'min:0']]);
        $held = HeldSale::create(['user_id' => $request->user()->id, 'label' => $d['label'] ?? null, 'cart' => $request->input('cart'), 'total' => $d['total'] ?? 0]);   // the whole cart as sent: customer, coupons, notes

        return response()->json(['id' => $held->id], 201);
    }

    public function held(Request $request)
    {
        Gate::authorize('pos.use');

        return response()->json(HeldSale::where('user_id', $request->user()->id)->latest('id')->get()->map(fn (HeldSale $h) => [
            'id' => $h->id, 'label' => $h->label, 'total' => (float) $h->total, 'lines' => count($h->cart['items'] ?? []), 'customer' => $h->cart['customer']['name'] ?? null, 'at' => $h->created_at?->toDateTimeString(),
        ])->values());
    }

    /** Hands the cart back and removes the hold, so the same cart can never be sold twice. */
    public function resume(Request $request, HeldSale $held)
    {
        Gate::authorize('pos.use');
        abort_unless($held->user_id === $request->user()->id, 403);
        $cart = $held->cart;
        $held->delete();

        return response()->json(['cart' => $cart]);
    }

    public function discard(Request $request, HeldSale $held)
    {
        Gate::authorize('pos.use');
        abort_unless($held->user_id === $request->user()->id, 403);
        $held->delete();

        return response()->json(['ok' => true]);
    }

    public function customers(Request $request)
    {
        Gate::authorize('pos.use');
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(Customer::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
            ->orderBy('name')->limit(8)->get(['id', 'name', 'phone', 'code', 'loyalty_points', 'credit_balance']));
    }

    private function present(RegisterSession $s): array
    {
        return [
            'id' => $s->id, 'opened_at' => $s->opened_at?->toDateTimeString(), 'cash_account' => $s->cashAccount?->name, 'cash_account_id' => $s->cash_account_id,
        ] + $this->registers->summary($s);
    }
}
