<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeldSale extends Model
{
    protected $guarded = [];

    protected $casts = ['cart' => 'array'];
}
