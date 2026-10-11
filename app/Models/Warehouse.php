<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $fillable = ['name', 'is_default', 'is_active'];

    protected $casts = ['is_default' => 'bool', 'is_active' => 'bool'];

    public static function default(): self
    {
        return static::where('is_default', true)->firstOrFail();
    }
}
