<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Courier extends Model
{
    protected $guarded = [];

    protected $casts = ['active' => 'boolean', 'config' => 'array'];
}
