<?php

namespace App\Support;

use Illuminate\Support\Arr;

class Feature
{
    /** Whether a flag (dot notation, e.g. "sales.quotations") is enabled. */
    public static function on(string $name): bool
    {
        return config('features.'.$name, false) === true;
    }

    /**
     * Flat map of every flag, keyed by dot notation.
     *
     * @return array<string, bool>
     */
    public static function all(): array
    {
        return array_map(fn ($v) => $v === true, Arr::dot(config('features', [])));
    }
}
