<?php

namespace App\Services\Inbox\Channels;

class MessengerChannel extends MetaChannel
{
    public function key(): string
    {
        return 'messenger';
    }

    protected function senderId(): ?string
    {
        return null;
    }
}
