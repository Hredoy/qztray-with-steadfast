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
        $idle = ($token?->last_used_at ?? $token?->created_at)?->lt(now()->subDays(60));

        return $token && ! $idle && ! $token->expires_at?->isPast() ? $token : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
