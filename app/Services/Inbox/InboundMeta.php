<?php

namespace App\Services\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Jobs\SendInboxPush;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Turns a verified Messenger/Instagram webhook into rows. Meta retries and reorders, so every step is safe to repeat. */
class InboundMeta
{
    /** webhook `object` => [channel, credential holding our own id for that object] */
    private const OBJECTS = ['page' => ['messenger', 'page_id'], 'instagram' => ['instagram', 'instagram_account_id']];

    public function handle(array $payload): void
    {
        $object = $payload['object'] ?? null;
        [$channel, $key] = is_string($object) ? (self::OBJECTS[$object] ?? [null, null]) : [null, null];
        $ownId = $channel ? (string) (Integration::credentials(MetaGraph::KEY)[$key] ?? '') : '';
        $entries = $payload['entry'] ?? [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            // Events for any other page/account (or while not configured) are ignored, never an error.
            if (! is_array($entry) || $ownId === '' || (string) ($entry['id'] ?? '') !== $ownId) {
                continue;
            }
            $events = $entry['messaging'] ?? [];
            foreach (is_array($events) ? $events : [] as $event) {
                // One poison event must not stop the others or turn the whole POST into a 500 Meta would retry forever.
                try {
                    $this->event($channel, $ownId, $event);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    private function event(string $channel, string $ownId, mixed $event): void
    {
        $senderId = is_array($event) ? ($event['sender']['id'] ?? null) : null;
        // Echoes are our own outgoing messages coming back; they are never inbound.
        if (! is_string($senderId) && ! is_int($senderId) || (string) $senderId === '' || (string) $senderId === $ownId || ! empty($event['message']['is_echo'])) {
            return;
        }
        $message = $event['message'] ?? null;
        $mid = is_array($message) ? ($message['mid'] ?? null) : null;
        if (is_string($mid) && $mid !== '' && mb_strlen($mid) <= 191) {
            $this->store($channel, (string) $senderId, $event, $message);
        } elseif (isset($event['read']['watermark']) && is_numeric($event['read']['watermark'])) {
            $this->read($channel, (string) $senderId, (int) $event['read']['watermark']);
        }
    }

    private function store(string $channel, string $senderId, array $event, array $data): void
    {
        $message = DB::transaction(function () use ($channel, $senderId, $event, $data) {
            $conversation = InboxConversation::createOrFirst(['channel' => $channel, 'external_id' => $senderId]);
            $at = CarbonImmutable::createFromTimestamp(intdiv((int) ($event['timestamp'] ?? time() * 1000), 1000), config('app.timezone'));

            $message = InboxMessage::createOrFirst(
                ['external_id' => $data['mid']],
                ['conversation_id' => $conversation->id, 'direction' => 'in', 'status' => 'received', 'sent_at' => $at] + $this->content($data),
            );
            if (! $message->wasRecentlyCreated) {
                return null;
            }

            $conversation = InboxConversation::lockForUpdate()->find($conversation->id);
            $conversation->unread_count++;
            $conversation->last_inbound_at = $conversation->last_inbound_at?->max($at) ?? $at;
            $conversation->last_message_at = $conversation->last_message_at?->max($at) ?? $at;
            $conversation->save();

            return $message;
        });
        if (! $message) {
            return;
        }

        // Committed: a queue worker can now find the row.
        SendInboxPush::dispatch($message->id);
        if ($message->media_id) {
            DownloadInboxMedia::dispatch($message->id);
        }

        // Network call after the commit, so a slow Graph never holds the database or loses the message.
        $conversation = InboxConversation::find($message->conversation_id);
        if ($conversation && $conversation->name === null && ($name = $this->profileName($senderId))) {
            $conversation->update(['name' => $name]);
        }
    }

    /** A Graph failure must never drop the message: the chat just has no name yet. */
    private function profileName(string $id): ?string
    {
        try {
            return app(MetaGraph::class)->profileName($id);
        } catch (Throwable) {
            return null;
        }
    }

    private function content(array $data): array
    {
        $attachment = is_array($data['attachments'] ?? null) ? ($data['attachments'][0] ?? null) : null;
        if (! is_array($attachment)) {
            return ['type' => 'text', 'body' => is_string($data['text'] ?? null) ? $data['text'] : ''];
        }

        $kind = is_string($attachment['type'] ?? null) ? $attachment['type'] : 'unknown';
        $url = $attachment['payload']['url'] ?? null;
        $url = is_string($url) && mb_strlen($url) <= 2000 ? $url : null;

        return match (true) {
            $url !== null && in_array($kind, ['image', 'audio', 'video', 'file'], true) => [
                'type' => $kind === 'file' ? 'document' : $kind,
                'body' => is_string($data['text'] ?? null) ? $data['text'] : null,
                'media_id' => $url,
            ],
            default => ['type' => 'unsupported', 'body' => "[$kind]"],
        };
    }

    /** One conditional write: a read receipt can never move a status backwards or touch inbound rows. */
    private function read(string $channel, string $senderId, int $watermarkMs): void
    {
        $conversation = InboxConversation::where(['channel' => $channel, 'external_id' => $senderId])->first();
        $conversation?->messages()->where('direction', 'out')->whereIn('status', ['sent', 'delivered'])
            ->where('sent_at', '<=', CarbonImmutable::createFromTimestampMs($watermarkMs, config('app.timezone')))
            ->update(['status' => 'read']);
    }
}
