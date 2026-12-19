<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\Integration;
use App\Services\Inbox\Channels\InstagramChannel;
use App\Services\Inbox\Channels\MessengerChannel;
use App\Services\Inbox\MetaException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaChannelTest extends TestCase
{
    use RefreshDatabase;

    private function connect(array $override = []): void
    {
        Integration::upsertCredentials('meta_pages', 'Meta Pages', $override + [
            'page_id' => 'PAGE1', 'page_access_token' => 'SECRET-TOKEN', 'instagram_account_id' => 'IG1', 'app_secret' => 's', 'verify_token' => 'v',
        ], true);
    }

    private function chat(string $channel): InboxConversation
    {
        return InboxConversation::create(['channel' => $channel, 'external_id' => 'PSID9', 'name' => 'Rahim', 'last_inbound_at' => now(), 'last_message_at' => now()]);
    }

    public function test_messenger_text_send_posts_to_page_messages_with_response_type(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['recipient_id' => 'PSID9', 'message_id' => 'm.1'])]);

        $id = app(MessengerChannel::class)->sendText($this->chat('messenger'), 'Hello');

        $this->assertSame('m.1', $id);
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://graph.facebook.com/v23.0/PAGE1/messages'
                && $r->hasHeader('Authorization', 'Bearer SECRET-TOKEN')
                && $r['messaging_type'] === 'RESPONSE'
                && $r['recipient'] === ['id' => 'PSID9']
                && $r['message'] === ['text' => 'Hello']
                && ! isset($r['tag']);
        });
    }

    public function test_instagram_text_send_uses_instagram_account_id(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['message_id' => 'ig.1'])]);

        $id = app(InstagramChannel::class)->sendText($this->chat('instagram'), 'Hi');

        $this->assertSame('ig.1', $id);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v23.0/IG1/messages' && $r['messaging_type'] === 'RESPONSE');
    }

    public function test_media_is_uploaded_as_filedata_attachment(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['message_id' => 'm.2'])]);
        $path = tempnam(sys_get_temp_dir(), 'm');
        file_put_contents($path, 'bytes');

        app(MessengerChannel::class)->sendMedia($this->chat('messenger'), 'document', $path, 'application/pdf', 'a.pdf', null);

        Http::assertSent(function (Request $r) {
            $parts = collect($r->data())->keyBy('name');

            return $r->url() === 'https://graph.facebook.com/v23.0/PAGE1/messages'
                && $parts['filedata']['filename'] === 'a.pdf'
                && json_decode($parts['message']['contents'], true) === ['attachment' => ['type' => 'file', 'payload' => ['is_reusable' => false]]]
                && $parts['messaging_type']['contents'] === 'RESPONSE';
        });
        unlink($path);
    }

    public function test_meta_error_becomes_meta_exception_with_meta_reason(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Outside of allowed window', 'code' => 10]], 400)]);

        $this->expectException(MetaException::class);
        $this->expectExceptionMessage('Outside of allowed window');
        app(MessengerChannel::class)->sendText($this->chat('messenger'), 'x');
    }

    public function test_connection_failure_is_a_readable_exception(): void
    {
        $this->connect();
        Http::fake(fn () => throw new ConnectionException('cURL error 6 with SECRET-TOKEN'));

        try {
            app(MessengerChannel::class)->sendText($this->chat('messenger'), 'x');
            $this->fail('Expected MetaException');
        } catch (MetaException $e) {
            $this->assertStringContainsString('Could not reach Meta', $e->getMessage());
            $this->assertStringNotContainsString('SECRET-TOKEN', $e->getMessage());
        }
    }

    public function test_missing_credentials_say_what_is_missing(): void
    {
        Integration::upsertCredentials('meta_pages', 'Meta Pages', ['page_id' => 'P'], true);

        $this->expectException(MetaException::class);
        $this->expectExceptionMessage('page_access_token is missing');
        app(MessengerChannel::class)->sendText($this->chat('messenger'), 'x');
    }

    public function test_instagram_without_account_id_says_so(): void
    {
        Integration::upsertCredentials('meta_pages', 'Meta Pages', ['page_id' => 'P', 'page_access_token' => 't'], true);

        $this->expectException(MetaException::class);
        $this->expectExceptionMessage('instagram_account_id is missing');
        app(InstagramChannel::class)->sendText($this->chat('instagram'), 'x');
    }

    public function test_rate_limit_error_marks_the_message_failed_with_a_readable_reason_and_is_never_retried_automatically(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['error' => ['message' => '(#613) Calls to this api have exceeded the rate limit.', 'code' => 613]], 400)]);

        try {
            app(MessengerChannel::class)->sendText($this->chat('messenger'), 'x');
            $this->fail('Expected MetaException');
        } catch (MetaException $e) {
            $this->assertStringContainsString('limiting', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_download_streams_to_path_without_the_page_token(): void
    {
        $this->connect();
        Http::fake(['scontent.fbcdn.net/*' => Http::response('IMG', 200, ['Content-Type' => 'image/jpeg'])]);
        $m = new \App\Models\InboxMessage(['media_id' => 'https://scontent.fbcdn.net/a.jpg']);
        $to = tempnam(sys_get_temp_dir(), 'd');

        $mime = app(MessengerChannel::class)->downloadMedia($m, $to);

        $this->assertSame('image/jpeg', $mime);
        $this->assertSame('IMG', file_get_contents($to));
        Http::assertSent(fn (Request $r) => ! $r->hasHeader('Authorization'));
        unlink($to);
    }

    public function test_caption_follows_the_file_as_text_and_the_file_id_is_returned(): void
    {
        $this->connect();
        Http::fakeSequence()->push(['message_id' => 'FILE'])->push(['message_id' => 'TEXT']);
        $path = tempnam(sys_get_temp_dir(), 'm');

        $id = app(MessengerChannel::class)->sendMedia($this->chat('messenger'), 'image', $path, 'image/png', 'a.png', 'Your parcel');

        $this->assertSame('FILE', $id);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => ($r['message'] ?? null) === ['text' => 'Your parcel']);
        unlink($path);
    }

    public function test_no_caption_means_one_request(): void
    {
        $this->connect();
        Http::fake(['*' => Http::response(['message_id' => 'FILE'])]);
        $path = tempnam(sys_get_temp_dir(), 'm');

        app(MessengerChannel::class)->sendMedia($this->chat('messenger'), 'image', $path, 'image/png', 'a.png', null);

        Http::assertSentCount(1);
        unlink($path);
    }

    public function test_caption_failure_does_not_fail_the_send_or_resend_the_file(): void
    {
        $this->connect();
        Http::fakeSequence()->push(['message_id' => 'FILE'])->push(['error' => ['message' => 'nope']], 400);
        $path = tempnam(sys_get_temp_dir(), 'm');

        $id = app(MessengerChannel::class)->sendMedia($this->chat('messenger'), 'image', $path, 'image/png', 'a.png', 'cap');

        $this->assertSame('FILE', $id);
        Http::assertSentCount(2);
        unlink($path);
    }

    public function test_missing_file_is_a_readable_exception(): void
    {
        $this->connect();
        Http::fake();

        $this->expectException(MetaException::class);
        $this->expectExceptionMessage('could not be read');
        try {
            app(MessengerChannel::class)->sendMedia($this->chat('messenger'), 'image', '/no/such/file', 'image/png', 'a.png', null);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_download_refuses_untrusted_urls_without_any_request(): void
    {
        $this->connect();
        Http::fake();
        $bad = ['http://scontent.fbcdn.net/a.jpg', 'https://evil.example/a.jpg', 'https://127.0.0.1/a.jpg', 'https://localhost/a.jpg', 'https://notfbcdn.net/a.jpg', 'https://fbcdn.net.evil.example/a'];

        foreach ($bad as $url) {
            try {
                app(MessengerChannel::class)->downloadMedia(new \App\Models\InboxMessage(['media_id' => $url]), sys_get_temp_dir().'/x');
                $this->fail("Accepted $url");
            } catch (MetaException $e) {
                $this->assertStringContainsString('untrusted', $e->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_download_redirect_is_refused_and_leaves_no_file(): void
    {
        $this->connect();
        Http::fake(['scontent.fbcdn.net/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/x'])]);
        $to = tempnam(sys_get_temp_dir(), 'd');

        try {
            app(MessengerChannel::class)->downloadMedia(new \App\Models\InboxMessage(['media_id' => 'https://scontent.fbcdn.net/a.jpg']), $to);
            $this->fail('Expected MetaException');
        } catch (MetaException $e) {
            $this->assertStringContainsString('redirected', $e->getMessage());
            $this->assertStringNotContainsString('169.254', $e->getMessage());
        }
        $this->assertFileDoesNotExist($to);
        Http::assertSentCount(1);
    }

    public function test_failed_download_leaves_no_partial_file(): void
    {
        $this->connect();
        Http::fake(['scontent.fbcdn.net/*' => Http::response('partial', 500)]);
        $to = tempnam(sys_get_temp_dir(), 'd');

        $this->expectException(MetaException::class);
        try {
            app(MessengerChannel::class)->downloadMedia(new \App\Models\InboxMessage(['media_id' => 'https://scontent.fbcdn.net/a.jpg']), $to);
        } finally {
            $this->assertFileDoesNotExist($to);
        }
    }

    public function test_messenger_outside_window_gets_no_template_text(): void
    {
        $this->connect();
        $this->actingAs($this->superAdmin());
        $chat = InboxConversation::create(['channel' => 'messenger', 'external_id' => 'P', 'name' => 'R', 'last_inbound_at' => now()->subHours(30), 'last_message_at' => now()]);

        foreach (['messages' => ['text' => 'Hi'], 'delivery-form' => []] as $path => $body) {
            $res = $this->postJson("/inbox/data/conversations/{$chat->id}/$path", $body)->assertStatus(422);
            $this->assertStringContainsString('reply window', $res->json('message'));
            $this->assertStringContainsString('customer must message first', $res->json('message'));
            $this->assertStringNotContainsString('template', strtolower($res->json('message')));
        }
    }

    public function test_connected_reflects_integration_changes_and_costs_one_query_per_request(): void
    {
        $registry = app(\App\Services\Inbox\Channels\ChannelRegistry::class);
        $this->assertSame([], $registry->connected());

        Integration::upsertCredentials('meta_pages', 'Meta Pages', ['page_id' => 'P', 'page_access_token' => 'T'], true);
        $this->assertSame(['messenger'], $registry->connected());

        Integration::upsertCredentials('meta_pages', 'Meta Pages', ['page_id' => 'P', 'page_access_token' => 'T', 'instagram_account_id' => 'IG'], true);
        $this->assertSame(['messenger', 'instagram'], $registry->connected());

        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();
        $registry->connected();
        $registry->connected();
        $registry->isConnected('messenger');
        $this->assertCount(0, \Illuminate\Support\Facades\DB::getQueryLog()); // memoised after the save-time reads above

        app('request')->attributes->remove(\App\Services\Inbox\Channels\ChannelRegistry::MEMO);
        \Illuminate\Support\Facades\DB::flushQueryLog();
        $registry->connected();
        $registry->connected();
        $this->assertCount(1, \Illuminate\Support\Facades\DB::getQueryLog());
    }
}
