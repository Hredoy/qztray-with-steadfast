<?php

namespace App\Services\Inbox\Channels;

use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Services\Inbox\MetaException;
use App\Services\Inbox\MetaGraph;

abstract class MetaChannel implements Channel
{
    public function __construct(protected MetaGraph $graph) {}

    /** The id whose /messages edge sends for this channel; null means the Page. */
    abstract protected function senderId(): ?string;

    public function windowHours(): int
    {
        return 24;
    }

    public function supportsTemplates(): bool
    {
        return false;
    }

    public function sendText(InboxConversation $c, string $body): string
    {
        return $this->graph->send($c->external_id, ['text' => $body], $this->senderId());
    }

    public function sendMedia(InboxConversation $c, string $type, string $path, string $mime, ?string $name, ?string $caption): string
    {
        $id = $this->graph->sendFile($c->external_id, $type === 'document' ? 'file' : $type, $path, $mime, $name ?? 'file', $this->senderId());

        // Meta attachments carry no caption, so it follows as text. The file is already delivered, so a failure here must not fail the send (a retry would duplicate the file).
        if (filled($caption)) {
            try {
                $this->sendText($c, $caption);
            } catch (MetaException $e) {
                report($e);
            }
        }

        return $id;
    }

    /** media_id holds the attachment URL for Meta channels. */
    public function downloadMedia(InboxMessage $m, string $toPath): string
    {
        return $this->graph->download($m->media_id, $toPath);
    }
}
