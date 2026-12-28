<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use HasImage;

    protected $guarded = [];
}
