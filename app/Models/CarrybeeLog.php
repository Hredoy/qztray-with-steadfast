<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarrybeeLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'request' => 'array',
        'response' => 'array',
    ];
}
