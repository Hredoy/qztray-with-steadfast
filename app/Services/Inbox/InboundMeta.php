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
        [$channel, $key] = self::OBJECTS[$payload['object'] ?? ''] ?? [null, null];
        $ownId = $channel ? (string) (Integration::credentials(MetaGraph::KEY)[$key] ?? '') : '';

        foreach ($payload['entry'] ?? [] as $entry) {
            // Events for any other page/account (or while not configured) are ignored, never an error.
            if ($ownId === '' || (string) ($entry['id'] ?? '') !== $ownId) {
                continue;
            }
            foreach ($entry['messaging'] ?? [] as $event) {
                $senderId = (string) ($event['sender']['id'] ?? '');
                // Echoes are our own outgoing messages coming back; they are never inbound.
                if ($senderId === '' || $senderId === $ownId || ! empty($event['message']['is_echo'])) {
                    continue;
                }
                if (isset($event['message']['mid'])) {
                    $this->store($channel, $senderId, $event);
                } elseif (isset($event['read']['watermark'])) {
                    $this->read($channel, $senderId, (int) $event['read']['watermark']);
                }
            }
        }
    }

    private function store(string $channel, string $senderId, array $event): void
    {
        $data = $event['message'];

        DB::transaction(function () use ($channel, $senderId, $event, $data) {
            $conversation = InboxConversation::createOrFirst(['channel' => $channel, 'external_id' => $senderId]);
            if ($conversation->wasRecentlyCreated) {
                $conversation->update(['name' => $this->profileName($senderId)]);
            }
            $at = CarbonImmutable::createFromTimestamp(intdiv((int) ($event['timestamp'] ?? time() * 1000), 1000), config('app.timezone'));

            $message = InboxMessage::createOrFirst(
                ['external_id' => $data['mid']],
                ['conversation_id' => $conversation->id, 'direction' => 'in', 'status' => 'received', 'sent_at' => $at] + $this->content($data),
            );
            if (! $message->wasRecentlyCreated) {
                return;
            }

            $conversation = InboxConversation::lockForUpdate()->find($conversation->id);
            $conversation->unread_count++;
            $conversation->last_inbound_at = $conversation->last_inbound_at?->max($at) ?? $at;
            $conversation->last_message_at = $conversation->last_message_at?->max($at) ?? $at;
            $conversation->save();

            SendInboxPush::dispatch($message->id);
            if ($message->media_id) {
                DownloadInboxMedia::dispatch($message->id);
            }
        });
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
        $attachment = $data['attachments'][0] ?? null;
        if ($attachment === null) {
            return ['type' => 'text', 'body' => $data['text'] ?? ''];
        }

        $kind = $attachment['type'] ?? 'unknown';
        $url = $attachment['payload']['url'] ?? null;

        return match (true) {
            $url !== null && in_array($kind, ['image', 'audio', 'video', 'file'], true) => [
                'type' => $kind === 'file' ? 'document' : $kind,
                'body' => $data['text'] ?? null,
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
