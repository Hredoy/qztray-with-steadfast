<?php

namespace App\Services\Inbox\Channels;

use App\Models\Integration;
use InvalidArgumentException;

class ChannelRegistry
{
    public const MEMO = 'inbox.connected_channels';

    /** channel key => integration key that enables it */
    private const INTEGRATIONS = ['whatsapp' => 'whatsapp_cloud', 'messenger' => 'meta_pages', 'instagram' => 'meta_pages'];

    public function for(string $channel): Channel
    {
        return match ($channel) {
            'whatsapp' => app(WhatsAppChannel::class),
            'messenger' => app(MessengerChannel::class),
            'instagram' => app(InstagramChannel::class),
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
        // Memo lives on the current request (not the container), so it cannot outlive a request or leak across tests;
        // Integration saves clear it (see Integration::booted).
        $attributes = app('request')->attributes;
        if (! $attributes->has(self::MEMO)) {
            $rows = Integration::query()->whereIn('key', array_unique(array_values(self::INTEGRATIONS)))->get()->keyBy('key');
            $attributes->set(self::MEMO, array_keys(array_filter(self::INTEGRATIONS, fn ($integration, $channel) => (bool) $rows->get($integration)?->is_enabled
                && ($channel !== 'instagram' || filled($rows->get($integration)->credentials['instagram_account_id'] ?? null)), ARRAY_FILTER_USE_BOTH)));
        }

        return $attributes->get(self::MEMO);
    }

    public function isConnected(string $channel): bool
    {
        return in_array($channel, $this->connected(), true);
    }
}
