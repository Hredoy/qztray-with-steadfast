<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Erp\PreorderSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PreorderSettingsController extends Controller
{
    public function edit()
    {
        return Inertia::render('settings/Preorder', ['policy' => PreorderSettings::get(), 'refundRules' => PreorderSettings::REFUND_RULES]);
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'refund_rule' => ['required', Rule::in(PreorderSettings::REFUND_RULES)],
            'deposit_min_percent' => ['required', 'numeric', 'between:0,100'],
            'non_refundable_after_quotation' => ['required', 'boolean'],
            'allow_cod' => ['boolean'],
        ]);
        PreorderSettings::save($d['refund_rule'], (float) $d['deposit_min_percent'], (bool) $d['non_refundable_after_quotation'], (bool) ($d['allow_cod'] ?? false));

        return back();
    }
}
