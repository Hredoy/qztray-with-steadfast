<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiToken extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'last_used_at',
        'expires_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** The token behind this plain text, unless it expired or sat unused for 60 days. */
    public static function findValid(string $plain): ?self
    {
        $token = static::query()->with('user')->where('token_hash', hash('sha256', $plain))->first();

        return $token?->usable() ? $token : null;
    }

    public function usable(): bool
    {
        return ! ($this->last_used_at ?? $this->created_at)?->lt(now()->subDays(60)) && ! $this->expires_at?->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
