<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Support\Catalog\CollectionRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CollectionController extends Controller
{
    private function rules(Request $r, ?int $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('collections', 'name')->ignore($ignore)],
            'rules' => ['nullable', 'array'],
            'rules.brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'rules.category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'rules.status' => ['nullable', 'in:active,inactive,draft'],
            'rules.in_stock' => ['nullable', 'boolean'],
            'rules.price_min' => ['nullable', 'numeric', 'min:0'],
            'rules.price_max' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function index()
    {
        return Inertia::render('catalog/Collections', [
            'rows' => Collection::orderBy('name')->get()->each(fn ($c) => $c->products_count = CollectionRules::query($c->rules ?? [])->count()),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $r)
    {
        Collection::create($r->validate($this->rules($r)));

        return back();
    }

    public function update(Request $r, Collection $collection)
    {
        $collection->update($r->validate($this->rules($r, $collection->id)));

        return back();
    }

    public function destroy(Collection $collection)
    {
        $collection->delete();

        return back();
    }

    public function preview(Request $r)
    {
        $data = $r->validate($this->rules($r));

        return response()->json(['count' => CollectionRules::query($data['rules'] ?? [])->count()]);
    }
}
