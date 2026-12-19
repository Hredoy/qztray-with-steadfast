<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InboxApiTest extends TestCase
{
    use RefreshDatabase;

    private InboxConversation $chat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Integration::upsertCredentials('whatsapp_cloud', 'WhatsApp Cloud API', [
            'access_token' => 'T', 'phone_number_id' => '111', 'business_account_id' => '222', 'app_secret' => 's', 'verify_token' => 'v',
        ], true);
        $this->chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'phone' => '8801712345678', 'name' => 'Rahim', 'last_inbound_at' => now(), 'last_message_at' => now(), 'unread_count' => 2]);
    }

    private function meta(): void
    {
        Http::fake([
            '*/media' => Http::response(['id' => 'MEDIA1']),
            '*message_templates*' => Http::response(['data' => [['name' => 'hello', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Hello!']]]]]),
            '*' => Http::response(['messages' => [['id' => 'wamid.sent']]]),
        ]);
    }

    private function url(string $path): string
    {
        return "/inbox/data/$path";
    }

    private function reply(array $data = ['text' => 'Hi'])
    {
        return $this->post($this->url("conversations/{$this->chat->id}/messages"), $data, ['Accept' => 'application/json']);
    }

    private function closeWindow(): void
    {
        $this->chat->update(['last_inbound_at' => now()->subHours(25)]);
    }

    public function test_all_routes_need_inbox_use(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson($this->url('conversations'))->assertForbidden();

        $user->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'plain')]);
        app('auth')->forgetGuards();
        $this->getJson('/api/mobile/inbox/conversations', ['Authorization' => 'Bearer plain'])->assertForbidden();
    }

    public function test_mobile_token_can_list_chats(): void
    {
        $this->superAdmin()->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'plain')]);
        $this->getJson('/api/mobile/inbox/conversations', ['Authorization' => 'Bearer plain'])
            ->assertOk()->assertJsonPath('data.0.name', 'Rahim')->assertJsonPath('data.0.window_open', true);
    }

    public function test_list_filters(): void
    {
        InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '1', 'name' => 'Karim', 'lead_status' => 'won', 'last_message_at' => now()->subDay()]);
        $this->actingAs($this->superAdmin());

        $this->getJson($this->url('conversations'))->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Rahim');
        $this->getJson($this->url('conversations?unread=1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Rahim');
        $this->getJson($this->url('conversations?lead_status=won'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Karim');
        $this->getJson($this->url('conversations?search=Kar'))->assertJsonCount(1, 'data');
    }

    public function test_opening_a_chat_clears_unread(): void
    {
        $this->chat->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Hello', 'status' => 'received', 'sent_at' => now()]);

        $this->actingAs($this->superAdmin())->getJson($this->url("conversations/{$this->chat->id}"))
            ->assertOk()->assertJsonPath('messages.0.body', 'Hello');
        $this->assertSame(0, $this->chat->fresh()->unread_count);
    }

    public function test_text_reply_is_sent_and_marked_sent(): void
    {
        $this->meta();
        $user = $this->superAdmin();
        $this->actingAs($user);

        $this->reply()->assertCreated()->assertJsonPath('message.status', 'sent');

        $m = InboxMessage::sole();
        $this->assertSame(['wamid.sent', $user->id, 'Hi'], [$m->external_id, $m->sent_by, $m->body]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/messages') && $r['to'] === '8801712345678' && $r['text']['body'] === 'Hi');
    }

    public function test_file_reply_uploads_then_sends(): void
    {
        $this->meta();
        $this->actingAs($this->superAdmin());

        $this->reply(['file' => UploadedFile::fake()->create('bill.pdf', 10, 'application/pdf'), 'text' => 'Bill'])->assertCreated()->assertJsonPath('message.type', 'document')->assertJsonPath('message.error', null);

        $m = InboxMessage::sole();
        $this->assertSame("inbox-out/{$m->id}", $m->media_path);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/messages') && $r['document']['id'] === 'MEDIA1' && $r['document']['filename'] === 'bill.pdf');
    }

    public function test_bad_or_empty_reply_is_422(): void
    {
        Http::fake();
        $this->actingAs($this->superAdmin());

        $this->reply([])->assertStatus(422);
        $this->reply(['file' => UploadedFile::fake()->create('x.html', 1, 'text/html')])->assertStatus(422);
        $this->reply(['file' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_reply_outside_window_is_422_and_nothing_goes_to_meta(): void
    {
        Http::fake();
        $this->closeWindow();

        $this->actingAs($this->superAdmin());
        $this->reply()->assertStatus(422);
        Http::assertNothingSent();
        $this->assertSame(0, InboxMessage::count());
    }

    public function test_template_works_outside_window(): void
    {
        $this->meta();
        $this->closeWindow();
        $this->actingAs($this->superAdmin());

        $this->postJson($this->url("conversations/{$this->chat->id}/template"), ['name' => 'hello', 'language' => 'en'])
            ->assertCreated()->assertJsonPath('message.body', 'Hello!')->assertJsonPath('message.status', 'sent');
        $this->postJson($this->url("conversations/{$this->chat->id}/template"), ['name' => 'other', 'language' => 'en'])->assertStatus(422);
        $this->getJson($this->url('templates'))->assertJsonPath('data.0.name', 'hello');
    }

    public function test_meta_error_saves_failed_message_with_reason(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Token expired.']], 401)]);
        $this->actingAs($this->superAdmin());

        $this->reply()->assertCreated()->assertJsonPath('message.status', 'failed')->assertJsonPath('message.error', 'Token expired.');
    }

    public function test_connection_timeout_saves_failed_message(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $this->actingAs($this->superAdmin());

        $this->reply()->assertCreated()->assertJsonPath('message.status', 'failed');
    }

    public function test_retry_only_for_failed(): void
    {
        $m = $this->chat->messages()->create(['direction' => 'out', 'type' => 'text', 'body' => 'Hi', 'status' => 'failed', 'error' => 'x', 'sent_at' => now()]);
        $this->meta();
        $this->actingAs($this->superAdmin());

        $this->postJson($this->url("messages/{$m->id}/retry"))->assertOk()->assertJsonPath('message.status', 'sent')->assertJsonPath('message.error', null);
        $this->postJson($this->url("messages/{$m->id}/retry"))->assertStatus(422);
        Http::assertSentCount(1);
    }

    private function media(string $mime, string $name, ?string $path = 'inbox/f'): InboxMessage
    {
        if ($path) {
            Storage::disk('local')->put($path, '<script>1</script>');
        }

        return $this->chat->messages()->create(['direction' => 'in', 'type' => 'document', 'status' => 'received', 'media_id' => 'm', 'media_path' => $path, 'media_mime' => $mime, 'media_name' => $name, 'sent_at' => now()]);
    }

    public function test_html_file_is_served_as_attachment(): void
    {
        $m = $this->media('text/html', '../x.html');
        $response = $this->actingAs($this->superAdmin())->get($this->url("messages/{$m->id}/media"))->assertOk();

        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_image_is_served_inline(): void
    {
        $m = $this->media('image/jpeg', 'a.jpg');
        $response = $this->actingAs($this->superAdmin())->get($this->url("messages/{$m->id}/media"))->assertOk();
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
    }

    public function test_media_not_downloaded_yet_is_404(): void
    {
        $m = $this->media('image/jpeg', 'a.jpg', null);
        $this->actingAs($this->superAdmin())->get($this->url("messages/{$m->id}/media"))->assertNotFound();
    }

    public function test_late_messages_show_in_the_order_they_were_sent(): void
    {
        $make = fn (string $body, int $minutesAgo) => $this->chat->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => $body, 'status' => 'received', 'sent_at' => now()->subMinutes($minutesAgo)]);
        $newest = $make('third', 1);
        $make('first', 30);
        $make('second', 20);
        $this->actingAs($this->superAdmin());

        $this->getJson($this->url("conversations/{$this->chat->id}"))
            ->assertJsonPath('messages.0.body', 'first')->assertJsonPath('messages.1.body', 'second')->assertJsonPath('messages.2.body', 'third');
        $this->getJson($this->url('conversations'))->assertJsonPath('data.0.preview', 'third');
        $this->getJson($this->url("conversations/{$this->chat->id}?before={$newest->id}"))
            ->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.body', 'second');
    }
}
