<?php

namespace App\Services\Inbox\Channels;

class InstagramChannel extends MetaChannel
{
    public function key(): string
    {
        return 'instagram';
    }

    protected function senderId(): string
    {
        return $this->graph->setting('instagram_account_id');
    }
}
