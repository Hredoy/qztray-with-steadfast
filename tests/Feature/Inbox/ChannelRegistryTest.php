<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\Integration;
use App\Services\Inbox\Channels\ChannelRegistry;
use App\Services\Inbox\Channels\WhatsAppChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class ChannelRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function enableWhatsApp(bool $enabled = true): void
    {
        Integration::upsertCredentials('whatsapp_cloud', 'WhatsApp Cloud API', [
            'access_token' => 'T', 'phone_number_id' => '111', 'business_account_id' => '222', 'app_secret' => 's', 'verify_token' => 'v',
        ], $enabled);
    }

    public function test_whatsapp_resolves_to_adapter(): void
    {
        $channel = app(ChannelRegistry::class)->for('whatsapp');

        $this->assertInstanceOf(WhatsAppChannel::class, $channel);
        $this->assertSame('whatsapp', $channel->key());
        $this->assertSame(24, $channel->windowHours());
        $this->assertTrue($channel->supportsTemplates());
    }

    public function test_unknown_channel_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ChannelRegistry::class)->for('telegram');
    }

    public function test_connected_lists_only_enabled_integrations(): void
    {
        $registry = app(ChannelRegistry::class);
        $this->assertSame([], $registry->connected());
        $this->assertFalse($registry->isConnected('whatsapp'));

        $this->enableWhatsApp(false);
        $this->assertSame([], $registry->connected());

        $this->enableWhatsApp();
        $this->assertSame(['whatsapp'], $registry->connected());
        $this->assertTrue($registry->isConnected('whatsapp'));
    }

    public function test_whatsapp_adapter_sends_text_through_cloud_client(): void
    {
        $this->enableWhatsApp();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.sent']]])]);
        $chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'phone' => '8801712345678', 'name' => 'Rahim']);

        $id = app(ChannelRegistry::class)->for('whatsapp')->sendText($chat, 'Hi');

        $this->assertSame('wamid.sent', $id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/messages') && $r->data() === [
            'messaging_product' => 'whatsapp', 'to' => '8801712345678', 'type' => 'text', 'text' => ['body' => 'Hi'],
        ]);
    }

    public function test_meta_channels_resolve_and_connect_by_saved_ids(): void
    {
        $registry = app(ChannelRegistry::class);
        $this->assertInstanceOf(\App\Services\Inbox\Channels\MessengerChannel::class, $registry->for('messenger'));
        $this->assertInstanceOf(\App\Services\Inbox\Channels\InstagramChannel::class, $registry->for('instagram'));

        Integration::upsertCredentials('meta_pages', 'Facebook & Instagram', ['page_id' => '333'], true);
        $this->assertSame(['messenger'], $registry->connected());

        Integration::upsertCredentials('meta_pages', 'Facebook & Instagram', ['page_id' => '333', 'instagram_account_id' => '444'], true);
        $this->enableWhatsApp();
        $this->assertSame(['whatsapp', 'messenger', 'instagram'], $registry->connected());
        $this->assertTrue($registry->isConnected('instagram'));

        Integration::upsertCredentials('meta_pages', 'Facebook & Instagram', ['page_id' => '333'], false);
        $this->assertSame(['whatsapp'], $registry->connected());
    }
}
