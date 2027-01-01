<?php

namespace App\Services\Shop;

use App\Models\CustomerAccount;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Support\Images;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** What a signed-in shopper sees and changes, shared by the website and the customer app. */
class CustomerAccounts
{
    public function __construct(private OrderTracking $tracking, private ShopCatalog $catalog) {}

    public static function profileRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:150'],
            'thana' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'zone' => ['nullable', 'in:inside,outside'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:2048'],
        ];
    }

    public static function passwordRules(): array
    {
        return [
            'current_password' => ['required', 'current_password:customer'],
            'password' => ['required', 'confirmed', Password::min(8)->max(200)],
        ];
    }

    public static function claimRules(): array
    {
        return ['link' => ['required', 'string', 'max:300']];
    }

    public function profile(CustomerAccount $account): array
    {
        return $account->only(['name', 'phone', 'address', 'thana', 'district', 'zone']) + [
            'avatar' => $account->avatar_path ? Storage::disk('public')->url($account->avatar_path) : null,
        ];
    }

    public function orders(CustomerAccount $account): LengthAwarePaginator
    {
        return WebOrder::with('items')->where('account_id', $account->id)->latest('id')->paginate(10)->through(function (WebOrder $o) {
            $view = $this->tracking->view($o);

            return [
                'id' => $o->id, 'number' => $o->number, 'date' => $o->created_at->toDateString(),
                'total' => $view['total'], 'status' => $view['status'], 'stage' => $view['stage'], 'expired' => $view['expired'], 'pay_by' => $view['pay_by'],
                'items' => $o->items->map(fn ($i) => "{$i->name} × {$i->qty}")->implode(', '),
                'variants' => $o->items->pluck('product_variant_id')->filter()->unique()->values(),
                'token' => Checkout::token($o->client_key),
                'can_cancel' => $o->status === 'pending' && ! $o->proofs()->exists() && ! $view['expired'],
            ];
        });
    }

    public function payments(CustomerAccount $account): LengthAwarePaginator
    {
        return WebPaymentProof::query()
            ->join('web_orders', 'web_orders.id', '=', 'web_payment_proofs.web_order_id')
            ->where('web_orders.account_id', $account->id)
            ->latest('web_payment_proofs.id')
            ->paginate(20, ['web_payment_proofs.*', 'web_orders.number'])
            ->through(fn (WebPaymentProof $p) => [
                'id' => $p->id, 'number' => $p->number, 'date' => $p->created_at->toDateString(), 'method' => $p->method,
                'amount' => (float) ($p->verified_amount ?? $p->claimed_amount), 'status' => $p->status, 'trx_id' => $p->trx_id,
            ]);
    }

    public function favourites(CustomerAccount $account): array
    {
        return $this->catalog->cards($account->favourites()->pluck('products.id')->all());
    }

    /** True when the product is now saved. */
    public function toggleFavourite(CustomerAccount $account, int $productId): bool
    {
        $favourites = $account->favourites();
        if ($favourites->detach($productId)) {
            return false;
        }
        abort_if($this->catalog->find($productId) === null, 404);
        $favourites->attach($productId);

        return true;
    }

    public function saveProfile(CustomerAccount $account, array $data, ?UploadedFile $avatar): void
    {
        $old = $account->avatar_path;
        unset($data['avatar']);
        if ($avatar) {
            $data['avatar_path'] = Images::store($avatar, 'avatars', max: 512, field: 'avatar');
        }
        $account->update($data);
        if ($old && $old !== $account->avatar_path) {
            Storage::disk('public')->delete($old);
        }
    }

    public function savePassword(CustomerAccount $account, string $password): void
    {
        $account->forceFill(['password' => $password, 'remember_token' => null])->save();
    }

    /**
     * Adds the one order whose link is given. The link proves that order only: anyone can place an order
     * under any number, so it says nothing about who owns the number.
     */
    public function claim(CustomerAccount $account, string $link): void
    {
        $token = basename((string) parse_url(trim($link), PHP_URL_PATH));
        $order = WebOrder::where('token_hash', hash('sha256', $token))->first();
        if (! $order || $order->phone_key !== $account->phone_key || ($order->account_id && $order->account_id !== $account->id)) {
            throw ValidationException::withMessages(['link' => __('This link does not match an order placed with your number.')]);
        }
        $order->update(['account_id' => $account->id]);
    }

    /** Only before any money was sent: after that, staff decide. */
    public function cancel(CustomerAccount $account, int $orderId): void
    {
        DB::transaction(function () use ($account, $orderId) {
            $order = WebOrder::where('account_id', $account->id)->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'pending' || $order->proofs()->exists()) {
                throw ValidationException::withMessages(['order' => __('This order can no longer be cancelled. Contact the shop.')]);
            }
            $order->update(['status' => 'cancelled']);
        });
    }
}
