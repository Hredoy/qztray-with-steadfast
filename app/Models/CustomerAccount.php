<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A shopper's login. Never grants anything in the staff system. */
class CustomerAccount extends Authenticatable
{
    use \Illuminate\Notifications\Notifiable;

    protected $fillable = ['name', 'phone', 'phone_key', 'password', 'avatar_path', 'address', 'thana', 'district', 'zone', 'active', 'notify_prefs'];

    protected $attributes = ['active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean', 'notify_prefs' => 'array'];

    public function favourites(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'customer_favourites');
    }

    public function pushTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PushToken::class);
    }

    /** What proves a session still belongs to the current password. */
    public function sessionStamp(): string
    {
        return hash('sha256', $this->password);
    }

    protected static function booted(): void
    {
        // A new password signs the other phones and browsers out, so they stop hearing about the account too.
        static::updated(function (self $account) {
            if (! $account->wasChanged('password')) {
                return;
            }
            $appSignIn = request()->attributes->get('customer_token')?->id;
            $browser = request()->cookie('push_token');
            PushToken::unlink(PushToken::where('customer_account_id', $account->id)
                ->when($appSignIn, fn ($q) => $q->where(fn ($w) => $w->whereNull('customer_token_id')->orWhere('customer_token_id', '!=', $appSignIn)))
                ->when($browser, fn ($q) => $q->where('token', '!=', $browser)));
        });
    }
}
