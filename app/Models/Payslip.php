<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payslip extends Model
{
    protected $guarded = [];

    protected $casts = ['adjustments' => 'array', 'paid_at' => 'date:Y-m-d'];
}
