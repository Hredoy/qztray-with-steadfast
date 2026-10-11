<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceList extends Model
{
    protected $fillable = ['code', 'name', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    public static function default(): self
    {
        return static::where('is_default', true)->firstOrFail();
    }
}
