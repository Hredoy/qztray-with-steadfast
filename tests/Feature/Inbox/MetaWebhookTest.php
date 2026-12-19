<?php

namespace Tests\Feature\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Jobs\SendInboxPush;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MetaWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Integration::upsertCredentials('meta_pages', 'Facebook and Instagram', [
            'page_id' => 'PAGE1', 'page_access_token' => 'T', 'instagram_account_id' => 'IG1', 'app_secret' => 'APPSECRET', 'verify_token' => 'VT',
        ], true);
        config(['services.meta.graph_url' => 'https://graph.test/v1']);
        Http::fake(['graph.test/*' => Http::response(['name' => 'Rahim'])]);
    }

    private function deliver(array $payload, ?string $secret = 'APPSECRET'): TestResponse
    {
        $raw = json_encode($payload);
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $server['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $raw, $secret);
        }

        return $this->call('POST', '/api/webhooks/meta', [], [], [], $server, $raw);
    }

    private function event(array $event, string $object = 'page', string $entryId = 'PAGE1'): array
    {
        return ['object' => $object, 'entry' => [['id' => $entryId, 'time' => 1, 'messaging' => [$event]]]];
    }

    private function incoming(array $message = [], array $event = [], string $object = 'page', string $entryId = 'PAGE1'): array
    {
        return $this->event($event + [
            'sender' => ['id' => 'PSID1'], 'recipient' => ['id' => $entryId], 'timestamp' => now()->timestamp * 1000,
            'message' => $message + ['mid' => 'm.1', 'text' => 'Hello'],
        ], $object, $entryId);
    }

    public function test_verification_with_token(): void
    {
        $this->get('/api/webhooks/meta?hub_mode=subscribe&hub_verify_token=VT&hub_challenge=123')->assertOk()->assertSee('123', false);
        $this->get('/api/webhooks/meta?hub_mode=subscribe&hub_verify_token=nope&hub_challenge=123')->assertForbidden();
    }

    public function test_bad_or_missing_signature_is_rejected(): void
    {
        $this->deliver($this->incoming(), 'WRONG')->assertForbidden();
        $this->deliver($this->incoming(), null)->assertForbidden();
        $this->assertSame(0, InboxMessage::count());
    }

    public function test_no_saved_secret_rejects_everything(): void
    {
        Integration::query()->delete();
        $this->deliver($this->incoming(), '')->assertForbidden();
        $this->deliver($this->incoming(), 'APPSECRET')->assertForbidden();
        $this->get('/api/webhooks/meta?hub_mode=subscribe&hub_verify_token=&hub_challenge=1')->assertForbidden();
    }

    public function test_messenger_text_is_stored_once_when_meta_repeats_it(): void
    {
        $this->deliver($this->incoming())->assertOk();
        $this->deliver($this->incoming())->assertOk();

        $chat = InboxConversation::sole();
        $this->assertSame(['messenger', 'PSID1', null], [$chat->channel, $chat->external_id, $chat->phone]);
        $this->assertSame(1, $chat->unread_count);
        $message = InboxMessage::sole();
        $this->assertSame(['in', 'received', 'text', 'Hello', 'm.1'], [$message->direction, $message->status, $message->type, $message->body, $message->external_id]);
        Queue::assertPushed(SendInboxPush::class, 1);
        Queue::assertNotPushed(DownloadInboxMedia::class);
    }

    public function test_instagram_event_creates_instagram_channel_chat(): void
    {
        $this->deliver($this->incoming([], [], 'instagram', 'IG1'))->assertOk();

        $this->assertSame('instagram', InboxConversation::sole()->channel);
        $this->assertSame(1, InboxMessage::count());
    }

    public function test_echo_of_our_own_message_is_not_an_inbound_message(): void
    {
        $this->deliver($this->incoming(['is_echo' => true]))->assertOk();
        // Some echoes arrive with the Page as sender instead.
        $this->deliver($this->incoming(['mid' => 'm.2'], ['sender' => ['id' => 'PAGE1'], 'recipient' => ['id' => 'PSID1']]))->assertOk();

        $this->assertSame(0, InboxMessage::count());
        $this->assertSame(0, InboxConversation::count());
        Queue::assertNothingPushed();
    }

    public function test_other_page_id_is_ignored_with_200(): void
    {
        $this->deliver($this->incoming([], [], 'page', 'OTHER'))->assertOk();
        $this->deliver($this->incoming([], [], 'instagram', 'PAGE1'))->assertOk();
        $this->deliver(['object' => 'whatsapp_business_account', 'entry' => []])->assertOk();

        $this->assertSame(0, InboxMessage::count());
    }

    public function test_attachment_message_queues_download(): void
    {
        $this->deliver($this->incoming(['text' => null, 'attachments' => [['type' => 'image', 'payload' => ['url' => 'https://scontent.xx.fbcdn.net/a.jpg']]]]))->assertOk();
        $this->deliver($this->incoming(['mid' => 'm.f', 'attachments' => [['type' => 'file', 'payload' => ['url' => 'https://cdn.fbsbx.com/d.pdf']]]]))->assertOk();
        $this->deliver($this->incoming(['mid' => 'm.s', 'text' => null, 'attachments' => [['type' => 'fallback']]]))->assertOk();

        $image = InboxMessage::where('external_id', 'm.1')->first();
        $this->assertSame(['image', 'https://scontent.xx.fbcdn.net/a.jpg', null], [$image->type, $image->media_id, $image->media_mime]);
        $this->assertSame('document', InboxMessage::where('external_id', 'm.f')->value('type'));
        $this->assertSame(['unsupported', '[fallback]'], [InboxMessage::where('external_id', 'm.s')->value('type'), InboxMessage::where('external_id', 'm.s')->value('body')]);
        Queue::assertPushed(DownloadInboxMedia::class, 2);
    }

    public function test_read_receipt_updates_sent_message_and_never_moves_status_backwards(): void
    {
        $chat = InboxConversation::create(['channel' => 'messenger', 'external_id' => 'PSID1']);
        $make = fn (string $id, string $dir, string $status, int $ago) => $chat->messages()->create([
            'external_id' => $id, 'direction' => $dir, 'type' => 'text', 'body' => 'x', 'status' => $status, 'sent_at' => now()->subMinutes($ago),
        ]);
        $make('old', 'out', 'sent', 10);
        $make('failed', 'out', 'failed', 10);
        $make('late', 'out', 'sent', 0);
        $make('in', 'in', 'received', 10);

        $read = ['sender' => ['id' => 'PSID1'], 'recipient' => ['id' => 'PAGE1'], 'read' => ['watermark' => now()->subMinutes(5)->timestamp * 1000]];
        $this->deliver($this->event($read))->assertOk();

        $this->assertSame('read', InboxMessage::where('external_id', 'old')->value('status'));
        $this->assertSame('failed', InboxMessage::where('external_id', 'failed')->value('status'));
        $this->assertSame('sent', InboxMessage::where('external_id', 'late')->value('status'));
        $this->assertSame('received', InboxMessage::where('external_id', 'in')->value('status'));
        $this->assertSame(0, $chat->fresh()->unread_count);
    }

    public function test_chat_name_comes_from_profile_and_falls_back_quietly(): void
    {
        $this->deliver($this->incoming())->assertOk();
        $this->assertSame('Rahim', InboxConversation::sole()->name);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.test/*' => Http::response(['error' => ['message' => 'nope']], 500)]);
        $this->deliver($this->incoming(['mid' => 'm.9'], ['sender' => ['id' => 'PSID2']]))->assertOk();

        $this->assertNull(InboxConversation::where('external_id', 'PSID2')->value('name'));
        $this->assertSame(1, InboxMessage::where('external_id', 'm.9')->count());
    }

    public function test_malformed_payloads_return_200_and_store_nothing(): void
    {
        $ev = fn (array $message) => $this->incoming($message);
        $bad = [
            ['object' => 'page', 'entry' => 'x'],
            ['object' => 'page', 'entry' => [['id' => 'PAGE1', 'messaging' => 'x']]],
            ['object' => ['page'], 'entry' => [['id' => 'PAGE1']]],
            ['object' => 'page', 'entry' => ['x']],
            $ev(['mid' => ['a']]),
            $ev(['mid' => str_repeat('a', 192)]),
            $ev(['mid' => 'm.n', 'text' => null, 'attachments' => null]) + [],
            $this->incoming([], ['message' => 'x']),
        ];
        foreach ($bad as $payload) {
            $this->deliver($payload)->assertOk();
        }

        $this->assertSame(0, InboxMessage::where('external_id', '!=', 'm.n')->count());
        $this->assertSame(0, InboxMessage::where('external_id', 'm.1')->count());
    }

    public function test_one_poison_event_does_not_block_a_valid_one(): void
    {
        $payload = $this->incoming(['mid' => 'm.ok']);
        array_unshift($payload['entry'][0]['messaging'], ['sender' => ['id' => 'PSID9'], 'message' => ['mid' => 'm.bad', 'attachments' => [['type' => ['x'], 'payload' => 'y']]]]);

        $this->deliver($payload)->assertOk();

        $this->assertSame(1, InboxMessage::where('external_id', 'm.ok')->count());
    }

    public function test_jobs_are_queued_once_per_new_message_not_for_repeats(): void
    {
        $this->deliver($this->incoming(['attachments' => [['type' => 'image', 'payload' => ['url' => 'https://scontent.xx.fbcdn.net/a.jpg']]]]))->assertOk();
        $this->deliver($this->incoming(['attachments' => [['type' => 'image', 'payload' => ['url' => 'https://scontent.xx.fbcdn.net/a.jpg']]]]))->assertOk();

        Queue::assertPushed(SendInboxPush::class, 1);
        Queue::assertPushed(DownloadInboxMedia::class, 1);
    }
}
