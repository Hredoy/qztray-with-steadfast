<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Tax;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Brands, units and taxes share one CRUD; the route default `kind` picks the table. */
class LookupController extends Controller
{
    private const KINDS = ['brands' => Brand::class, 'units' => Unit::class, 'taxes' => Tax::class];

    private function model(Request $r): string
    {
        return self::KINDS[$r->route('kind')];
    }

    private function rules(Request $r, ?int $ignore = null): array
    {
        $kind = $r->route('kind');
        $rules = ['name' => ['required', 'string', 'max:255', Rule::unique($kind, 'name')->ignore($ignore)]];
        if ($kind === 'taxes') {
            $rules['rate'] = ['required', 'numeric', 'between:0,100'];
        }

        return $kind === 'brands' ? $rules + Brand::IMAGE_RULES : $rules;
    }

    private function save(Request $r, Model $row, array $data): void
    {
        $row->fill(Arr::except($data, ['image', 'remove_image']))->save();
        if ($row instanceof Brand) {
            $row->saveImage($r);
        }
    }

    public function index(Request $r)
    {
        return Inertia::render('catalog/Lookups', [
            'kind' => $r->route('kind'),
            'rows' => ($this->model($r))::orderBy('name')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $this->save($r, new ($this->model($r)), $r->validate($this->rules($r)));

        return back();
    }

    public function update(Request $r, int $id)
    {
        $this->save($r, ($this->model($r))::findOrFail($id), $r->validate($this->rules($r, $id)));

        return back();
    }

    public function destroy(Request $r, int $id)
    {
        ($this->model($r))::findOrFail($id)->delete();

        return back();
    }
}
