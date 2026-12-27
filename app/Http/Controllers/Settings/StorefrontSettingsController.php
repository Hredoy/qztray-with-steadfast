<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PolicyPages;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StorefrontSettingsController extends Controller
{
    public function edit()
    {
        return Inertia::render('settings/Storefront', [
            'settings' => CheckoutSettings::get(),
            'policies' => collect(PolicyPages::PAGES)->mapWithKeys(fn ($p) => [$p => PolicyPages::get($p)]),
        ]);
    }

    public function update(Request $r)
    {
        $data = $r->validate([
            'bkash' => ['nullable', 'string', 'max:200'],
            'nagad' => ['nullable', 'string', 'max:200'],
            'bank' => ['nullable', 'string', 'max:500'],
            'delivery_inside' => ['required', 'numeric', 'between:0,10000'],
            'delivery_outside' => ['required', 'numeric', 'between:0,10000'],
            'cod_enabled' => ['required', 'boolean'],
            'policies' => ['sometimes', 'array'],
            'policies.*' => ['nullable', 'string', 'max:5000'],
        ]);
        CheckoutSettings::save(\Illuminate\Support\Arr::except($data, 'policies'));
        foreach (array_intersect_key($data['policies'] ?? [], array_flip(PolicyPages::PAGES)) as $page => $text) {
            PolicyPages::save($page, (string) $text);
        }

        return back();
    }
}
