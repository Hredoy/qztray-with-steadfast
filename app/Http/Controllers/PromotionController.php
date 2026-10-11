<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PromotionController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'active'); // running promotions first; 'all' shows the rest too
        $rows = Promotion::withCount('redemptions')->orderBy('priority')->orderByDesc('id')->get()
            ->map(fn (Promotion $p) => $this->present($p))
            ->when($status !== 'all', fn ($c) => $c->where('status', $status))->values();

        return Inertia::render('promotions/Index', [
            'rows' => $rows,
            'filters' => ['status' => $status],
            'statuses' => ['active', 'scheduled', 'expired', 'exhausted', 'disabled'],
        ]);
    }

    public function create()
    {
        return Inertia::render('promotions/Form', ['promotion' => null] + $this->lookups());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $p = Promotion::create($this->columns($data));
        $p->syncTargets($this->targetsFor($data));

        return redirect()->route('promotions.index')->with('success', 'Promotion created.');
    }

    public function edit(Promotion $promotion)
    {
        return Inertia::render('promotions/Form', ['promotion' => $this->present($promotion, true)] + $this->lookups());
    }

    public function update(Request $request, Promotion $promotion)
    {
        $data = $this->validated($request, $promotion->id);
        $promotion->update($this->columns($data));
        $promotion->syncTargets($this->targetsFor($data));

        return redirect()->route('promotions.index')->with('success', 'Promotion updated.');
    }

    /** Quick enable / disable from the list. */
    public function toggle(Promotion $promotion)
    {
        $promotion->update(['active' => ! $promotion->active]);

        return back();
    }

    public function destroy(Promotion $promotion)
    {
        $promotion->delete(); // redemptions go with it (cascade); past invoices keep their discount amounts

        return redirect()->route('promotions.index')->with('success', 'Promotion deleted.');
    }

    /** Redemptions log. */
    public function show(Promotion $promotion)
    {
        return Inertia::render('promotions/Show', [
            'promotion' => $this->present($promotion),
            'redemptions' => $promotion->redemptions()->with(['invoice:id,invoice_id', 'customer:id,name'])->latest('id')->paginate(25)->through(fn ($r) => [
                'id' => $r->id, 'amount' => (float) $r->amount, 'at' => $r->created_at?->toDateTimeString(),
                'invoice' => $r->invoice ? ['id' => $r->invoice->id, 'number' => $r->invoice->invoice_id] : null,
                'customer' => $r->customer?->name,
            ]),
            'total_discount' => (float) $promotion->redemptions()->sum('amount'),
        ]);
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $request->merge(['code' => ($c = strtoupper(trim((string) $request->input('code')))) !== '' ? $c : null]); // codes are stored upper-case, so uniqueness is checked that way
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('promotions', 'code')->ignore($ignore)],
            'kind' => ['required', Rule::in(Promotion::KINDS)],
            'value_type' => ['required', 'in:percent,fixed'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'buy_qty' => ['nullable', 'integer', 'min:1'],
            'get_qty' => ['nullable', 'integer', 'min:1'],
            'min_qty' => ['nullable', 'integer', 'min:1'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'scope' => ['required', 'in:all,product,category,brand'],
            'targets' => ['nullable', 'array'],
            'targets.product' => ['nullable', 'array'],
            'targets.product.*' => ['integer', 'exists:products,id'],
            'targets.category' => ['nullable', 'array'],
            'targets.category.*' => ['integer', 'exists:categories,id'],
            'targets.brand' => ['nullable', 'array'],
            'targets.brand.*' => ['integer', 'exists:brands,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'priority' => ['nullable', 'integer', 'between:-1000,1000'],
            'stackable' => ['boolean'],
            'active' => ['boolean'],
        ]);
        $kind = $d['kind'];
        if (in_array($kind, ['line', 'order'], true) && (float) ($d['value'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['value' => 'A discount value above zero is required.']);
        }
        if (($d['value_type'] ?? 'percent') === 'percent' && (float) ($d['value'] ?? 0) > 100) {
            throw ValidationException::withMessages(['value' => 'A percentage cannot exceed 100.']);
        }
        if ($kind === 'bxgy' && (empty($d['buy_qty']) || empty($d['get_qty']))) {
            throw ValidationException::withMessages(['buy_qty' => 'Buy and get quantities are required.']);
        }
        if ($d['scope'] !== 'all' && empty($d['targets'][$d['scope']] ?? [])) {
            throw ValidationException::withMessages(['scope' => 'Pick at least one '.$d['scope'].' to target.']);
        }

        return $d;
    }

    /** Targets only count for the chosen scope on kinds that use scopes; anything else is dropped. */
    private function targetsFor(array $d): array
    {
        $scoped = in_array($d['kind'], ['line', 'bxgy'], true) && $d['scope'] !== 'all';

        return $scoped ? [$d['scope'] => $d['targets'][$d['scope']] ?? []] : [];
    }

    /** Only the columns that matter for the chosen kind are stored. */
    private function columns(array $d): array
    {
        $kind = $d['kind'];
        $scoped = in_array($kind, ['line', 'bxgy'], true);

        return [
            'name' => $d['name'], 'code' => ($d['code'] ?? null) ? strtoupper($d['code']) : null, 'kind' => $kind,
            'value_type' => $d['value_type'], 'value' => in_array($kind, ['free_delivery'], true) ? 0 : ($d['value'] ?? 0),
            'buy_qty' => $kind === 'bxgy' ? $d['buy_qty'] : null, 'get_qty' => $kind === 'bxgy' ? $d['get_qty'] : null,
            'min_qty' => $kind === 'line' ? ($d['min_qty'] ?? null) : null,
            'min_order_amount' => $d['min_order_amount'] ?? null, 'max_discount' => $d['max_discount'] ?? null,
            'scope' => $scoped ? $d['scope'] : 'all',
            'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null,
            'usage_limit' => $d['usage_limit'] ?? null, 'per_customer_limit' => $d['per_customer_limit'] ?? null,
            'priority' => $d['priority'] ?? 100, 'stackable' => $d['stackable'] ?? true, 'active' => $d['active'] ?? true,
        ];
    }

    private function present(Promotion $p, bool $withTargets = false): array
    {
        $row = $p->only(['id', 'name', 'code', 'kind', 'value_type', 'value', 'buy_qty', 'get_qty', 'min_qty', 'min_order_amount', 'max_discount', 'scope', 'usage_limit', 'per_customer_limit', 'priority', 'stackable', 'active'])
            + ['starts_at' => $p->starts_at?->format('Y-m-d\TH:i'), 'ends_at' => $p->ends_at?->format('Y-m-d\TH:i'), 'status' => $p->status(),
                'redemptions_count' => $p->redemptions_count ?? $p->redemptions()->count()];
        if ($withTargets) {
            $t = $p->targets()->get();
            $row['targets'] = [
                'product' => $t->where('target_type', 'product')->pluck('target_id')->values(),
                'category' => $t->where('target_type', 'category')->pluck('target_id')->values(),
                'brand' => $t->where('target_type', 'brand')->pluck('target_id')->values(),
            ];
            $row['target_products'] = Product::whereIn('id', $row['targets']['product'])->get(['id', 'name']);
        }

        return $row;
    }

    private function lookups(): array
    {
        return ['categories' => Category::orderBy('name')->get(['id', 'name']), 'brands' => Brand::orderBy('name')->get(['id', 'name'])];
    }
}
