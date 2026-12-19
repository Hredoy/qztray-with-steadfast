<?php

namespace App\Services\Inbox\Channels;

use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Services\Inbox\WhatsAppCloud;

class WhatsAppChannel implements Channel
{
    public function __construct(private WhatsAppCloud $cloud) {}

    public function key(): string
    {
        return 'whatsapp';
    }

    public function windowHours(): int
    {
        return 24;
    }

    public function supportsTemplates(): bool
    {
        return true;
    }

    public function sendText(InboxConversation $c, string $body): string
    {
        return $this->cloud->sendText($c->external_id, $body);
    }

    public function sendMedia(InboxConversation $c, string $type, string $path, string $mime, ?string $name, ?string $caption): string
    {
        return $this->cloud->sendMedia($c->external_id, $type, $path, $mime, $name ?? 'file', $caption);
    }

    public function sendTemplate(string $to, string $name, string $language): string
    {
        return $this->cloud->sendTemplate($to, $name, $language);
    }

    public function downloadMedia(InboxMessage $m, string $toPath): string
    {
        return $this->cloud->downloadMedia($m->media_id, $toPath);
    }
}
