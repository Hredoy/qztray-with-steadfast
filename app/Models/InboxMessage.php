<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboxMessage extends Model
{
    protected $fillable = [
        'conversation_id', 'external_id', 'direction', 'type', 'body', 'media_id', 'media_path',
        'media_mime', 'media_name', 'template_name', 'template_language', 'status', 'error', 'sent_by', 'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(InboxConversation::class, 'conversation_id');
    }
}
