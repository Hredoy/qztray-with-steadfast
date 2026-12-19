<?php

namespace App\Models;

use App\Services\Inbox\Channels\ChannelRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InboxConversation extends Model
{
    // Staff and customers are in Bangladesh: follow-up dates and the reminder run on Dhaka days, not the app's UTC.
    public const FOLLOWUP_TIMEZONE = 'Asia/Dhaka';

    public const LEAD_STATUSES = ['new', 'interested', 'won', 'lost'];

    protected $fillable = [
        'channel', 'external_id', 'name', 'phone', 'customer_id', 'lead_status', 'lead_note',
        'last_message_at', 'last_inbound_at', 'unread_count',
        'followup_at', 'marketing_opt_in_at', 'marketing_opt_in_source',
    ];

    protected $casts = ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'unread_count' => 'integer',
        'followup_at' => 'date', 'marketing_opt_in_at' => 'datetime'];

    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class, 'conversation_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(InboxMessage::class, 'conversation_id')->ofMany(['sent_at' => 'max', 'id' => 'max']);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Free-form replies are allowed for the channel's window after the customer's last message. */
    public function windowOpen(): bool
    {
        return (bool) $this->last_inbound_at?->gt(now()->subHours((app(ChannelRegistry::class)->find($this->channel)?->windowHours() ?? 24)));
    }
}
