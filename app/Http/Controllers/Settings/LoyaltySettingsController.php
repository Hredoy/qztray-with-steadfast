<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Customers\LoyaltyService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LoyaltySettingsController extends Controller
{
    public function edit()
    {
        return Inertia::render('settings/Loyalty', ['settings' => LoyaltyService::settings()]);
    }

    public function update(Request $r, LoyaltyService $loyalty)
    {
        $d = $r->validate([
            'enabled' => ['required', 'boolean'],
            'earn_per_100' => ['required', 'numeric', 'min:0', 'max:1000'],
            'redeem_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'min_redeem_points' => ['required', 'integer', 'min:0'],
            'max_redeem_percent' => ['required', 'numeric', 'between:0,100'],
            'earn_history' => ['required', 'boolean'],
            'tiers' => ['nullable', 'array', 'max:10'],
            'tiers.*.name' => ['required', 'string', 'max:40'],
            'tiers.*.min_spent' => ['required', 'numeric', 'min:0'],
            'tiers.*.multiplier' => ['required', 'numeric', 'min:1', 'max:10'],
        ]);
        $wasOn = LoyaltyService::enabled();
        LoyaltyService::save($d + ['tiers' => $d['tiers'] ?? []]);

        // "Earn on past orders": switching loyalty on with the history option credits earlier deliveries once.
        $credited = ($d['enabled'] && $d['earn_history'] && ! $wasOn) ? $loyalty->backfillHistory() : null;

        return back()->with('success', $credited === null ? 'Loyalty settings saved.' : "Loyalty settings saved. {$credited} past order(s) earned points.");
    }

    /** Manual re-run of the history credit (idempotent per invoice). */
    public function backfill(LoyaltyService $loyalty)
    {
        abort_unless(LoyaltyService::enabled(), 422, 'Enable loyalty first.');

        return back()->with('success', $loyalty->backfillHistory().' past order(s) earned points.');
    }
}
