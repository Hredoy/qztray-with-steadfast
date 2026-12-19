<?php

namespace Tests\Feature\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Models\Customer;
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

    public function test_list_filters_by_channel(): void
    {
        $this->chat('whatsapp');
        $this->chat('messenger', ['external_id' => 'P1']);
        $this->chat('instagram', ['external_id' => 'I1']);

        $this->getJson('/inbox/data/conversations?channel=messenger')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.channel', 'messenger');
        $this->getJson('/inbox/data/conversations?channel=bogus')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/inbox/data/conversations?channel=instagram&search=nobody')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_customer_for_messenger_chat_requires_phone(): void
    {
        $chat = $this->chat('messenger', ['external_id' => 'P1']);

        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'Rahim'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['phone' => '01712345678'])->assertStatus(422)->assertJsonValidationErrors('name');

        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'Rahim', 'phone' => '+880 1712-345678'])
            ->assertOk()->assertJsonPath('conversation.customer.name', 'Rahim');
        $this->assertSame('8801712345678', $chat->fresh()->phone);
        $this->assertNotNull($chat->fresh()->customer_id);
    }

    public function test_customer_for_messenger_chat_reuses_existing_phone_match(): void
    {
        $existing = Customer::create(['name' => 'Old', 'phone' => '01712345678']);
        $chat = $this->chat('instagram', ['external_id' => 'I1']);

        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'New', 'phone' => '+8801712345678'])->assertOk();

        $this->assertSame($existing->id, $chat->fresh()->customer_id);
        $this->assertSame(1, Customer::count());
    }

    public function test_invalid_phone_is_422(): void
    {
        $chat = $this->chat('messenger', ['external_id' => 'P1']);

        foreach (['12345', 'abcdefghijk', '1234567890123456'] as $phone) {
            $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'R', 'phone' => $phone])->assertStatus(422)->assertJsonValidationErrors('phone');
        }
        $this->assertNull($chat->fresh()->customer_id);
    }

    public function test_phone_is_stored_in_canonical_880_form_whatever_way_it_is_typed(): void
    {
        foreach (['01712345678', '+8801712345678', '8801712345678', '+880 (1712) 345-678'] as $i => $typed) {
            Customer::query()->delete();
            $chat = $this->chat('messenger', ['external_id' => 'P'.$i]);

            $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'Rahim', 'phone' => $typed])->assertOk();

            $this->assertSame('8801712345678', $chat->fresh()->phone, $typed);
            $this->assertSame('01712345678', Customer::find($chat->fresh()->customer_id)->phone, $typed);
        }
    }

    public function test_phone_length_limits_and_foreign_number(): void
    {
        $chat = $this->chat('messenger', ['external_id' => 'P1']);
        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'R', 'phone' => '017123456'])->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->postJson("/inbox/data/conversations/{$chat->id}/customer", ['name' => 'R', 'phone' => '123456789012345'])->assertOk();
        $this->assertSame('123456789012345', $chat->fresh()->phone);
        $this->assertSame('+123456789012345', Customer::find($chat->fresh()->customer_id)->phone);
    }

    public function test_whatsapp_chat_with_null_phone_keeps_old_behaviour(): void
    {
        $chat = $this->chat('whatsapp');

        $this->postJson("/inbox/data/conversations/{$chat->id}/customer")->assertOk();

        $this->assertSame('01712345678', Customer::find($chat->fresh()->customer_id)->phone);
    }

    public function test_meta_rate_limit_on_send_is_saved_failed_without_retry(): void
    {
        Integration::upsertCredentials('meta_pages', 'Meta Pages', [
            'page_id' => 'PAGE1', 'page_access_token' => 'SECRET-TOKEN', 'instagram_account_id' => 'IG1', 'app_secret' => 's', 'verify_token' => 'v',
        ], true);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Too many calls', 'code' => 613]], 400)]);
        $chat = $this->chat('messenger', ['external_id' => 'P1']);

        $this->postJson("/inbox/data/conversations/{$chat->id}/messages", ['text' => 'Hi'])
            ->assertCreated()->assertJsonPath('message.status', 'failed');

        $this->assertSame('failed', $chat->messages()->first()->status);
        Http::assertSentCount(1);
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
