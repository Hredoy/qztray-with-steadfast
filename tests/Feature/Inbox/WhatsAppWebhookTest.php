<?php

namespace Tests\Feature\Inbox;

use App\Jobs\DownloadInboxMedia;
use App\Models\Integration;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Integration::upsertCredentials('whatsapp_cloud', 'WhatsApp Cloud API', [
            'access_token' => 'T', 'phone_number_id' => '111', 'business_account_id' => '222', 'app_secret' => 'APPSECRET', 'verify_token' => 'VT',
        ], true);
    }

    private function deliver(array $payload, ?string $secret = 'APPSECRET'): TestResponse
    {
        $raw = json_encode($payload);
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $server['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $raw, $secret);
        }

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], $server, $raw);
    }

    private function payload(array $value, string $numberId = '111'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '222', 'changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => $numberId]] + $value]]]]];
    }

    private function incoming(array $message): array
    {
        return $this->payload([
            'contacts' => [['wa_id' => '8801712345678', 'profile' => ['name' => 'Rahim']]],
            'messages' => [$message + ['from' => '8801712345678', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]],
        ]);
    }

    private function statusUpdate(string $status, array $extra = []): array
    {
        return $this->payload(['statuses' => [['id' => 'wamid.out', 'status' => $status] + $extra]]);
    }

    private function outgoing(): InboxMessage
    {
        $c = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678']);

        return $c->messages()->create(['external_id' => 'wamid.out', 'direction' => 'out', 'type' => 'text', 'body' => 'x', 'status' => 'sent']);
    }

    public function test_verification(): void
    {
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=VT&hub.challenge=123')->assertOk()->assertSee('123', false);
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=123')->assertForbidden();
    }

    public function test_bad_or_missing_signature_is_rejected(): void
    {
        $this->deliver($this->incoming([]), 'WRONG')->assertForbidden();
        $this->deliver($this->incoming([]), null)->assertForbidden();
        $this->assertSame(0, InboxMessage::count());
    }

    public function test_no_saved_app_secret_rejects_everything(): void
    {
        Integration::query()->delete();
        $this->deliver($this->incoming([]), '')->assertForbidden();
        $this->deliver($this->incoming([]), 'APPSECRET')->assertForbidden();
    }

    public function test_text_message_is_stored_once(): void
    {
        $this->deliver($this->incoming([]))->assertOk();
        $this->deliver($this->incoming([]))->assertOk();

        $this->assertSame(1, InboxMessage::count());
        $c = InboxConversation::sole();
        $this->assertSame(1, $c->unread_count);
        $this->assertSame('Rahim', $c->name);
        $this->assertSame('8801712345678', $c->phone);
        $this->assertSame('Hello', InboxMessage::sole()->body);
        $this->assertTrue($c->windowOpen());
    }

    public function test_old_message_does_not_open_the_window(): void
    {
        $this->deliver($this->incoming(['timestamp' => (string) now()->subDays(2)->timestamp]))->assertOk();
        $this->assertFalse(InboxConversation::sole()->windowOpen());
    }

    public function test_late_message_keeps_newest_times(): void
    {
        $newer = now()->subMinute()->timestamp;
        $this->deliver($this->incoming(['id' => 'wamid.new', 'timestamp' => (string) $newer]));
        $this->deliver($this->incoming(['id' => 'wamid.old', 'timestamp' => (string) now()->subDays(2)->timestamp]));

        $c = InboxConversation::sole();
        $this->assertSame($newer, $c->last_inbound_at->timestamp);
        $this->assertSame($newer, $c->last_message_at->timestamp);
        $this->assertSame(2, $c->unread_count);
    }

    public function test_status_never_goes_backwards(): void
    {
        $m = $this->outgoing();
        $this->deliver($this->statusUpdate('read'))->assertOk();
        $this->deliver($this->statusUpdate('delivered'))->assertOk();
        $this->assertSame('read', $m->fresh()->status);
    }

    public function test_failed_status_keeps_the_reason(): void
    {
        $m = $this->outgoing();
        $this->deliver($this->statusUpdate('failed', ['errors' => [['title' => 'Message undeliverable']]]))->assertOk();
        $this->assertSame('failed', $m->fresh()->status);
        $this->assertSame('Message undeliverable', $m->fresh()->error);
    }

    public function test_sticker_location_reaction_contacts_and_buttons(): void
    {
        $cases = [
            'sticker' => ['sticker' => ['id' => 'm1', 'mime_type' => 'image/webp']],
            'location' => ['location' => ['latitude' => 23.8, 'longitude' => 90.4]],
            'reaction' => ['reaction' => ['emoji' => '👍']],
            'contacts' => ['contacts' => [['name' => ['formatted_name' => 'Karim']]]],
            'button' => ['button' => ['text' => 'Yes please']],
            'something_new' => [],
        ];
        foreach ($cases as $type => $extra) {
            $this->deliver($this->incoming(['id' => "wamid.$type", 'type' => $type] + $extra))->assertOk();
            $m = InboxMessage::where('external_id', "wamid.$type")->sole();
            $this->assertNotEmpty($m->body ?? $m->media_id, $type);
        }
        $this->assertStringContainsString('23.8,90.4', InboxMessage::where('external_id', 'wamid.location')->sole()->body);
        $this->assertSame('Yes please', InboxMessage::where('external_id', 'wamid.button')->sole()->body);
        $this->assertSame('image', InboxMessage::where('external_id', 'wamid.sticker')->sole()->type);
    }

    public function test_media_message_queues_download(): void
    {
        $this->deliver($this->incoming(['type' => 'document', 'document' => ['id' => 'm9', 'mime_type' => 'application/pdf', 'filename' => 'bill.pdf', 'caption' => 'my bill']]));

        $m = InboxMessage::sole();
        $this->assertSame(['document', 'm9', 'bill.pdf', 'my bill'], [$m->type, $m->media_id, $m->media_name, $m->body]);
        Queue::assertPushed(DownloadInboxMedia::class, 1);
    }

    public function test_download_job_stores_file(): void
    {
        $this->deliver($this->incoming(['type' => 'image', 'image' => ['id' => 'm9', 'mime_type' => 'image/jpeg']]));
        Storage::fake('local');
        Http::fake(['https://cdn.test/*' => Http::response('BYTES'), '*' => Http::response(['url' => 'https://cdn.test/f', 'mime_type' => 'image/jpeg'])]);

        app()->call([new DownloadInboxMedia(InboxMessage::sole()->id), 'handle']);

        $m = InboxMessage::sole();
        $this->assertSame("inbox-in/{$m->id}", $m->media_path);
        $this->assertSame('BYTES', Storage::disk('local')->get($m->media_path));
    }

    public function test_other_phone_number_id_is_ignored(): void
    {
        $payload = $this->incoming([]);
        $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '999';
        $this->deliver($payload)->assertOk();
        $this->assertSame(0, InboxMessage::count());
    }

    public function test_large_media_is_streamed_to_disk_with_a_long_timeout(): void
    {
        $this->deliver($this->incoming(['type' => 'video', 'video' => ['id' => 'm9', 'mime_type' => 'video/mp4']]));
        Storage::fake('local');
        $options = [];
        Http::fake(function ($request, array $o) use (&$options) {
            if (str_starts_with($request->url(), 'https://cdn.test/')) {
                $options = $o;

                return Http::response('BYTES');
            }

            return Http::response(['url' => 'https://cdn.test/f', 'mime_type' => 'video/mp4']);
        });

        $job = new DownloadInboxMedia(InboxMessage::sole()->id);
        app()->call([$job, 'handle']);

        $this->assertNotEmpty($options['sink'] ?? null, 'must not hold the file in memory');
        $this->assertGreaterThanOrEqual(300, $options['timeout']);
        $this->assertGreaterThan($options['timeout'], $job->timeout);
        $this->assertGreaterThan($job->timeout, config('queue.connections.database.retry_after'));
        $this->assertSame('BYTES', Storage::disk('local')->get(InboxMessage::sole()->media_path));
    }

    public function test_status_write_does_not_overwrite_a_later_status(): void
    {
        $m = $this->outgoing();
        // Another request stores "read" just before this one writes.
        $raced = false;
        DB::beforeExecuting(function (string $sql) use (&$raced, $m) {
            if (! $raced && str_starts_with($sql, 'update "inbox_messages"')) {
                $raced = true;
                DB::table('inbox_messages')->where('id', $m->id)->update(['status' => 'read']);
            }
        });

        $this->deliver($this->statusUpdate('delivered'))->assertOk();

        $this->assertTrue($raced);
        $this->assertSame('read', DB::table('inbox_messages')->where('id', $m->id)->value('status'));
    }
}
