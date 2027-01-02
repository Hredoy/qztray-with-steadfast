<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime'];

    public function sends(): HasMany
    {
        return $this->hasMany(CampaignSend::class);
    }
}
