<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stores credentials/config for third-party integrations (couriers, payment
 * gateways, etc.) so they can be managed from the Integrations settings page
 * instead of only via .env.
 */
class Integration extends Model
{
    protected $fillable = [
        'key',
        'name',
        'credentials',
        'is_enabled',
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'is_enabled' => 'boolean',
    ];

    public static function credentials(string $key): array
    {
        return static::query()->where('key', $key)->value('credentials') ?? [];
    }

    public static function isEnabled(string $key): bool
    {
        return (bool) static::query()->where('key', $key)->value('is_enabled');
    }

    public static function upsertCredentials(string $key, string $name, array $credentials, bool $enabled): self
    {
        return static::query()->updateOrCreate(
            ['key' => $key],
            ['name' => $name, 'credentials' => $credentials, 'is_enabled' => $enabled]
        );
    }
}
