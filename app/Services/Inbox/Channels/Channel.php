<?php

namespace App\Services\Inbox\Channels;

use App\Models\InboxConversation;
use App\Models\InboxMessage;

interface Channel
{
    public function key(): string;

    /** Hours after the customer's last message during which free-form replies are allowed. */
    public function windowHours(): int;

    public function supportsTemplates(): bool;

    /** @return string the platform's message id */
    public function sendText(InboxConversation $c, string $body): string;

    /** @return string the platform's message id */
    public function sendMedia(InboxConversation $c, string $type, string $path, string $mime, ?string $name, ?string $caption): string;

    /** Streams the media to $toPath and returns its mime type. */
    public function downloadMedia(InboxMessage $m, string $toPath): string;
}
