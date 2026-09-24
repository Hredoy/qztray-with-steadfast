<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PathaoLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'request' => 'array',
        'response' => 'array',
    ];
}
