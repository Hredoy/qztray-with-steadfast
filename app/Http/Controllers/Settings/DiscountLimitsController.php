<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\Erp\DiscountLimits;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DiscountLimitsController extends Controller
{
    public function edit()
    {
        return Inertia::render('settings/DiscountLimits', [
            'limits' => DiscountLimits::get(),
            'roles' => Role::where('name', '!=', 'super_admin')->orderBy('name')->get(['name', 'label']),
        ]);
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'default_max_percent' => ['required', 'numeric', 'between:0,100'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        DiscountLimits::save((float) $d['default_max_percent'], $d['roles'] ?? []);

        return back();
    }
}
