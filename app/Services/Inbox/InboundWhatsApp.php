<?php

namespace App\Services\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Jobs\SendInboxPush;
use App\Models\Customer;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Turns a verified WhatsApp webhook into rows. Meta retries and reorders, so every step is safe to repeat. */
class InboundWhatsApp
{
    private const STATUS_RANK = ['sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public function handle(array $payload): void
    {
        $numberId = Integration::credentials(WhatsAppCloud::KEY)['phone_number_id'] ?? null;

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (($value['metadata']['phone_number_id'] ?? null) !== $numberId) {
                    continue;
                }
                $names = collect($value['contacts'] ?? [])->pluck('profile.name', 'wa_id');
                foreach ($value['messages'] ?? [] as $message) {
                    if (isset($message['id'], $message['from'])) {
                        $this->store($message, $names[$message['from']] ?? null);
                    }
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $this->status($status);
                }
            }
        }
    }

    private function store(array $data, ?string $name): void
    {
        DB::transaction(function () use ($data, $name) {
            $conversation = InboxConversation::createOrFirst(
                ['channel' => 'whatsapp', 'external_id' => $data['from']],
                ['name' => $name, 'phone' => $data['from']],
            );
            if ($conversation->wasRecentlyCreated) {
                $conversation->update(['customer_id' => Customer::matchingPhone(Customer::localPhone($data['from']))?->id]);
            }
            $at = CarbonImmutable::createFromTimestamp((int) ($data['timestamp'] ?? time()), config('app.timezone'));

            $message = InboxMessage::createOrFirst(
                ['external_id' => $data['id']],
                ['conversation_id' => $conversation->id, 'direction' => 'in', 'status' => 'received', 'sent_at' => $at] + $this->content($data),
            );
            if (! $message->wasRecentlyCreated) {
                return;
            }

            $conversation = InboxConversation::lockForUpdate()->find($conversation->id);
            $conversation->unread_count++;
            $conversation->name = $name ?? $conversation->name;
            $conversation->last_inbound_at = $conversation->last_inbound_at?->max($at) ?? $at;
            $conversation->last_message_at = $conversation->last_message_at?->max($at) ?? $at;
            $conversation->save();

            SendInboxPush::dispatch($message->id);
            if ($message->media_id) {
                DownloadInboxMedia::dispatch($message->id);
            }
        });
    }

    private function content(array $data): array
    {
        $type = $data['type'] ?? 'unknown';
        $part = $data[$type] ?? [];

        return match ($type) {
            'text' => ['type' => 'text', 'body' => $part['body'] ?? ''],
            'image', 'sticker', 'audio', 'video', 'document' => [
                'type' => $type === 'sticker' ? 'image' : $type,
                'body' => $part['caption'] ?? null,
                'media_id' => $part['id'] ?? null,
                'media_mime' => $part['mime_type'] ?? null,
                'media_name' => isset($part['filename']) ? mb_substr($part['filename'], 0, 200) : null,
            ],
            'button' => ['type' => 'text', 'body' => $part['text'] ?? '[button]'],
            'interactive' => ['type' => 'text', 'body' => $part['button_reply']['title'] ?? $part['list_reply']['title'] ?? '[interactive]'],
            'location' => ['type' => 'text', 'body' => 'https://maps.google.com/?q='.($part['latitude'] ?? '').','.($part['longitude'] ?? '')],
            'reaction' => ['type' => 'unsupported', 'body' => trim('[reaction] '.($part['emoji'] ?? ''))],
            'contacts' => ['type' => 'unsupported', 'body' => trim('[contact] '.collect($part)->pluck('name.formatted_name')->implode(', '))],
            default => ['type' => 'unsupported', 'body' => "[$type]"],
        };
    }

    private function status(array $data): void
    {
        $status = $data['status'] ?? '';
        $rank = self::STATUS_RANK[$status] ?? null;
        if ($status !== 'failed' && $rank === null) {
            return;
        }
        // One conditional write: parallel requests cannot move a status backwards.
        $below = $status === 'failed'
            ? ['sending', 'sent']
            : array_keys(array_filter(self::STATUS_RANK, fn ($r) => $r < $rank));
        $change = $status === 'failed'
            ? ['status' => 'failed', 'error' => mb_substr($data['errors'][0]['title'] ?? 'WhatsApp could not deliver it.', 0, 500)]
            : ['status' => $status];

        InboxMessage::where('external_id', $data['id'] ?? '')->where('direction', 'out')->whereIn('status', $below)->update($change);
    }
}
