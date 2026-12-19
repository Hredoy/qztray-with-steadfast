<?php

namespace App\Jobs;

use App\Models\InboxMessage;
use App\Services\Inbox\Channels\ChannelRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

class DownloadInboxMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    // Longer than the download, shorter than the queue's retry_after.
    public int $timeout = 330;

    /** Seconds between tries: long enough to ride out an internet cut. */
    public array $backoff = [30, 120, 600, 3600];

    public function __construct(public int $messageId) {}

    public function handle(ChannelRegistry $channels): void
    {
        $message = InboxMessage::find($this->messageId);
        if (! $message?->media_id || $message->media_path) {
            return;
        }

        $temp = tempnam(sys_get_temp_dir(), 'inbox');
        try {
            $mime = $channels->for($message->conversation->channel)->downloadMedia($message, $temp);
            // The queue worker runs as root and Apache does not: its own folder, readable by others.
            $path = Storage::disk('local')->putFileAs('inbox-in', new File($temp), (string) $message->id, ['directory_visibility' => 'public']);
            if (! $path) {
                throw new \RuntimeException('Could not save the media file.');
            }
            // tempnam() makes the file owner-only.
            @chmod(Storage::disk('local')->path($path), 0644);
        } finally {
            @unlink($temp);
        }

        $message->update(['media_path' => $path, 'media_mime' => $mime]);
    }
}
