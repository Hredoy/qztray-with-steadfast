<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpeningBatch extends Model
{
    protected $fillable = ['batch_id', 'payload', 'applied_at'];

    protected $casts = ['payload' => 'array', 'applied_at' => 'datetime'];
}
