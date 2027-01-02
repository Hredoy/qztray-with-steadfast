<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'locale',
        'password',
        'department_id',
        'designation_id',
        'notify_prefs',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    private ?array $permissionNames = null;

    /** One query per request per user; '*' (super_admin) grants everything. */
    public function hasPermission(string $name): bool
    {
        $this->permissionNames ??= \Illuminate\Support\Facades\DB::table('permissions')
            ->join('permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')
            ->where('role_user.user_id', $this->id)->pluck('permissions.name')->all();

        return in_array('*', $this->permissionNames, true) || in_array($name, $this->permissionNames, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles()->where('name', 'super_admin')->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'notify_prefs' => 'array',
        ];
    }

    public function pushTokens(): HasMany
    {
        return $this->hasMany(PushToken::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    protected static function booted(): void
    {
        // A new password stops alerts to every other phone and browser of this person.
        static::updated(function (self $user) {
            if (! $user->wasChanged('password')) {
                return;
            }
            $appSignIn = request()->attributes->get('apiToken')?->id;
            $browser = request()->cookie('push_token');
            $user->pushTokens()
                ->when($appSignIn, fn ($q) => $q->where(fn ($w) => $w->whereNull('api_token_id')->orWhere('api_token_id', '!=', $appSignIn)))
                ->when($browser, fn ($q) => $q->where('token', '!=', $browser))
                ->delete();
        });
    }
}
