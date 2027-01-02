<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Models\CustomerToken;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Staff side of shoppers' logins: find one, reset a forgotten password, switch it off. */
class CustomerAccountController extends Controller
{
    public function index(Request $request)
    {
        $q = (string) $request->query('q');

        return Inertia::render('web-orders/Accounts', [
            'q' => $q,
            'accounts' => CustomerAccount::query()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
                ->latest('id')->paginate(25, ['id', 'name', 'phone', 'active', 'created_at'])->withQueryString(),
        ]);
    }

    /** The new password is shown once, for staff to read to the customer. */
    public function reset(CustomerAccount $account)
    {
        $password = Str::password(10, symbols: false);
        $account->forceFill(['password' => $password, 'remember_token' => null])->save();

        return back()->with('success', __('New password for :phone: :password', ['phone' => $account->phone, 'password' => $password]));
    }

    public function toggle(CustomerAccount $account)
    {
        $account->forceFill(['active' => ! $account->active, 'remember_token' => null])->save();
        // Signs the app out now: an unused token would otherwise work again once the login is switched back on.
        CustomerToken::where('customer_account_id', $account->id)->delete();
        // Their phones stop hearing about this account.
        \App\Models\PushToken::unlink(\App\Models\PushToken::where('customer_account_id', $account->id));

        return back();
    }
}
