<?php

namespace App\Jobs;

use App\Models\InboxMessage;
use App\Services\Inbox\WhatsAppCloud;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class DownloadInboxMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds between tries: long enough to ride out an internet cut. */
    public array $backoff = [30, 120, 600, 3600];

    public function __construct(public int $messageId) {}

    public function handle(WhatsAppCloud $whatsApp): void
    {
        $message = InboxMessage::find($this->messageId);
        if (! $message?->media_id || $message->media_path) {
            return;
        }

        $file = $whatsApp->downloadMedia($message->media_id);
        // The queue worker runs as root and Apache does not: its own folder, readable by others.
        $path = "inbox-in/{$message->id}";
        if (! Storage::disk('local')->put($path, $file['contents'], ['directory_visibility' => 'public'])) {
            throw new \RuntimeException('Could not save the media file.');
        }

        $message->update(['media_path' => $path, 'media_mime' => $file['mime']]);
    }
}
