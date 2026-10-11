<?php

namespace App\Http\Controllers;

use App\Models\CustomerGroup;
use App\Models\PriceList;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CustomerGroupController extends Controller
{
    public function index()
    {
        return Inertia::render('customers/Groups', [
            'rows' => CustomerGroup::with('priceList:id,name')->withCount('customers')->orderBy('name')->get(),
            'priceLists' => PriceList::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        CustomerGroup::create($this->data($request));

        return back();
    }

    public function update(Request $request, CustomerGroup $customerGroup)
    {
        $customerGroup->update($this->data($request));

        return back();
    }

    public function destroy(CustomerGroup $customerGroup)
    {
        // Block rather than silently un-group customers (FK is nullOnDelete).
        if ($customerGroup->customers()->exists()) {
            throw ValidationException::withMessages(['group' => __('Group has customers; move them to another group first.')]);
        }
        $customerGroup->delete();

        return back();
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_list_id' => ['nullable', 'integer', 'exists:price_lists,id'],
            'default_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'terms_days' => ['required', 'integer', 'min:0', 'max:3650'],
        ]);
    }
}
