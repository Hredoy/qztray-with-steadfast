<?php

namespace App\Jobs;

use App\Models\InboxMessage;
use App\Models\PushToken;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SendInboxPush implements ShouldQueue
{
    use Queueable;

    // One try: a repeated notification is worse than a missed one, the message is in the inbox either way.
    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = InboxMessage::with('conversation')->find($this->messageId);
        if (! $message) {
            return;
        }

        $devices = PushToken::with('user')->get()->filter(fn ($d) => $d->user->can('inbox.use'))->values();

        foreach ($devices->chunk(100) as $chunk) {
            $chunk = $chunk->values();
            $results = Http::connectTimeout(5)->timeout(20)->post('https://exp.host/--/api/v2/push/send', $chunk->map(fn ($d) => [
                'to' => $d->token,
                'title' => $message->conversation->name ?: $message->conversation->phone ?: 'New message',
                'body' => Str::limit($message->body ?: '['.$message->type.']', 100),
                'sound' => 'default',
                'channelId' => 'default',
                'data' => ['conversationId' => $message->conversation_id],
            ])->all())->throw()->json('data', []);

            foreach ($results as $i => $result) {
                if (($result['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    $chunk[$i]?->delete();
                }
            }
        }
    }
}
