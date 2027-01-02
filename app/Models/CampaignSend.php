<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignSend extends Model
{
    protected $guarded = [];

    protected $casts = ['ok' => 'boolean', 'opened_at' => 'datetime'];
}
