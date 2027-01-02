<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The customer app's sign-in. Separate from staff tokens, so a shopper can never reach a staff route. */
class CustomerToken extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'stamp'];

    protected $casts = ['last_used_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (self $token) => PushToken::unlink(PushToken::where('customer_token_id', $token->id)));
    }

    /** The plain token, shown once. */
    public static function issue(CustomerAccount $account): string
    {
        $plain = Str::random(64);
        self::create(['customer_account_id' => $account->id, 'token_hash' => hash('sha256', $plain), 'stamp' => $account->sessionStamp()]);

        return $plain;
    }

    /** Null, and the row deleted, once idle for 60 days, the login is off, or the password changed. */
    public static function findValid(string $plain): ?self
    {
        $token = self::with('account')->where('token_hash', hash('sha256', $plain))->first();
        if (! $token) {
            return null;
        }
        $idle = ($token->last_used_at ?? $token->created_at)->lt(now()->subDays(60));
        if ($idle || ! $token->account?->active || $token->stamp !== $token->account->sessionStamp()) {
            $token->delete();

            return null;
        }
        $token->forceFill(['last_used_at' => now()])->save();

        return $token;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }
}
