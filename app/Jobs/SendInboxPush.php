<?php

namespace App\Jobs;

use App\Models\InboxMessage;
use App\Services\Push\Notify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendInboxPush implements ShouldQueue
{
    use Queueable;

    // One try: a repeated notification is worse than a missed one, the message is in the inbox either way.
    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = InboxMessage::find($this->messageId);
        // No sender or text: this shows on lock screens.
        $message && Notify::staff('inbox_message', [], ['url' => '/inbox', 'conversationId' => $message->conversation_id]);
    }
}
