<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Erp\TaxSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TaxSettingsController extends Controller
{
    public function edit()
    {
        return Inertia::render('settings/Tax', ['tax' => TaxSettings::default()]);
    }

    public function update(Request $r)
    {
        $d = $r->validate(['rate' => ['required', 'numeric', 'between:0,100'], 'inclusive' => ['required', 'boolean']]);
        TaxSettings::save((float) $d['rate'], (bool) $d['inclusive']);

        return back();
    }
}
