<?php

namespace Tests\Feature\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use App\Services\Inbox\Channels\Channel;
use App\Services\Inbox\Channels\ChannelRegistry;
use App\Services\Inbox\Channels\WhatsAppChannel;
use App\Services\Inbox\ChannelException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InboxChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Integration::upsertCredentials('whatsapp_cloud', 'WhatsApp Cloud API', [
            'access_token' => 'T', 'phone_number_id' => '111', 'business_account_id' => '222', 'app_secret' => 's', 'verify_token' => 'v',
        ], true);
        $this->actingAs($this->superAdmin());
    }

    /** Messenger has no driver yet: a test-only 24h channel stands in so the controller can be exercised. */
    private function fakeMessenger(): void
    {
        $this->app->bind(ChannelRegistry::class, fn () => new class extends ChannelRegistry
        {
            public function for(string $channel): Channel
            {
                if ($channel !== 'messenger') {
                    return parent::for($channel);
                }

                return new class extends WhatsAppChannel
                {
                    public function __construct() {}

                    public function key(): string
                    {
                        return 'messenger';
                    }

                    public function supportsTemplates(): bool
                    {
                        return false;
                    }

                    public function windowHours(): int
                    {
                        return 1;
                    }

                    public function sendText($c, string $body): string
                    {
                        return 'mid.1';
                    }
                };
            }
        });
    }

    private function chat(string $channel, array $extra = []): InboxConversation
    {
        return InboxConversation::create($extra + [
            'channel' => $channel, 'external_id' => '8801712345678', 'name' => 'Rahim',
            'last_inbound_at' => now(), 'last_message_at' => now(),
        ]);
    }

    public function test_conversation_json_has_channel_and_template_support(): void
    {
        $this->chat('whatsapp');

        $this->getJson('/inbox/data/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.channel', 'whatsapp')
            ->assertJsonPath('data.0.supports_templates', true);
    }

    public function test_template_endpoints_are_422_for_non_whatsapp_chat(): void
    {
        $this->fakeMessenger();
        Http::fake();
        $chat = $this->chat('messenger');
        $failed = $chat->messages()->create(['direction' => 'out', 'type' => 'template', 'body' => 'x', 'template_name' => 'hello', 'template_language' => 'en', 'status' => 'failed', 'sent_at' => now()]);

        $this->postJson("/inbox/data/conversations/{$chat->id}/template", ['name' => 'hello', 'language' => 'en'])->assertStatus(422);
        $this->postJson("/inbox/data/messages/{$failed->id}/retry")->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_reply_to_messenger_chat_outside_its_window_is_422_and_nothing_is_sent(): void
    {
        $this->fakeMessenger();
        Http::fake();
        // 2h old: closed by the channel's 1h window, though still inside WhatsApp's 24h.
        $chat = $this->chat('messenger', ['last_inbound_at' => now()->subHours(2)]);

        $this->postJson("/inbox/data/conversations/{$chat->id}/messages", ['text' => 'Hi'])->assertStatus(422);

        $this->assertSame(0, $chat->messages()->count());
        Http::assertNothingSent();
    }

    public function test_reply_to_messenger_chat_inside_its_window_is_sent(): void
    {
        $this->fakeMessenger();
        $chat = $this->chat('messenger', ['last_inbound_at' => now()->subMinutes(30)]);

        $this->postJson("/inbox/data/conversations/{$chat->id}/messages", ['text' => 'Hi'])
            ->assertCreated()->assertJsonPath('message.status', 'sent');
    }

    public function test_list_survives_a_channel_the_registry_does_not_know(): void
    {
        $this->chat('whatsapp');
        $this->chat('telegram', ['external_id' => 't1', 'name' => 'Odd']);

        $this->getJson('/inbox/data/conversations')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['channel' => 'telegram', 'supports_templates' => false, 'window_open' => true]);
    }

    public function test_download_job_keeps_message_when_attachment_url_fails(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $chat = $this->chat('whatsapp');
        $message = $chat->messages()->create(['direction' => 'in', 'type' => 'image', 'media_id' => 'MEDIA1', 'status' => 'received', 'sent_at' => now()]);

        try {
            (new DownloadInboxMedia($message->id))->handle(app(ChannelRegistry::class));
            $this->fail('The job should throw so the queue retries it.');
        } catch (ChannelException) {
            // expected: the queue retries it
        }

        $message = InboxMessage::find($message->id);
        $this->assertSame('MEDIA1', $message->media_id);
        $this->assertNull($message->media_path);
    }
}
