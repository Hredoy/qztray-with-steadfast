<?php

namespace App\Services\Inbox\Channels;

use App\Models\Integration;
use InvalidArgumentException;

class ChannelRegistry
{
    /** channel key => integration key that enables it */
    private const INTEGRATIONS = ['whatsapp' => 'whatsapp_cloud'];

    public function for(string $channel): Channel
    {
        return match ($channel) {
            'whatsapp' => app(WhatsAppChannel::class),
            default => throw new InvalidArgumentException("Unknown inbox channel [$channel]."),
        };
    }

    /** @return list<string> */
    public function connected(): array
    {
        return array_keys(array_filter(self::INTEGRATIONS, fn ($integration) => Integration::isEnabled($integration)));
    }

    public function isConnected(string $channel): bool
    {
        return in_array($channel, $this->connected(), true);
    }
}
