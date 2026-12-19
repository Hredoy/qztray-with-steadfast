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

    /** Like for(), but null for a channel with no driver, so list and read paths never fail on it. */
    public function find(?string $channel): ?Channel
    {
        try {
            return $channel === null ? null : $this->for($channel);
        } catch (InvalidArgumentException) {
            return null;
        }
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
