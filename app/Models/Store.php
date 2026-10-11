<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    protected $fillable = ['name', 'is_default', 'is_active'];

    protected $casts = ['is_default' => 'bool', 'is_active' => 'bool'];
}
