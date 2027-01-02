<?php

namespace App\Models;

use App\Services\Push\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Notifications\Notifiable;

/** One phone or browser: a staff member's (user_id), a shopper's (customer_account_id) or a guest's (neither). */
class PushToken extends Model
{
    use Notifiable;

    protected $fillable = ['user_id', 'api_token_id', 'customer_account_id', 'customer_token_id', 'token', 'platform', 'locale', 'notify_prefs'];

    protected $casts = ['notify_prefs' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }

    public function apiToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class);
    }

    /** A staff phone follows its app sign-in; a staff browser lasts 60 days from its last visit. */
    public function signedIn(): bool
    {
        if (! $this->user_id) {
            return true;
        }

        return $this->api_token_id ? (bool) $this->apiToken?->usable() : $this->updated_at->gt(now()->subDays(60));
    }

    /** Signing out: the phone stops hearing about the account and its orders, but keeps what the person switched off. */
    public static function unlink(Builder $devices): void
    {
        foreach ($devices->with('account')->whereNull('user_id')->whereNotNull('customer_account_id')->get() as $device) {
            $device->orders()->detach($device->orders()->where('account_id', $device->customer_account_id)->pluck('web_orders.id'));
            $device->forceFill([
                'notify_prefs' => ($device->account?->notify_prefs ?? []) + ($device->notify_prefs ?? []) ?: null,
                'customer_account_id' => null,
                'customer_token_id' => null,
            ])->save();
        }
    }

    /** Orders this device holds the secret link of. */
    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(WebOrder::class, 'push_token_web_order');
    }

    /** The person's switches count; a guest's are kept on the device. */
    public function wantsPush(string $channel): bool
    {
        $owner = $this->user_id ? $this->user : ($this->customer_account_id ? $this->account : $this);

        return Notify::on($owner?->notify_prefs, $channel);
    }
}
