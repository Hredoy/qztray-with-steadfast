<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionTarget extends Model
{
    public $timestamps = false;

    protected $fillable = ['promotion_id', 'target_type', 'target_id'];
}
