<?php

namespace Tests\Feature\Inbox;

use App\Jobs\SendInboxPush;
use App\Models\InboxConversation;
use App\Models\Integration;
use App\Models\User;
use App\Services\Inbox\InboundWhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\FakesFirebase;
use Tests\TestCase;

class InboxPushTest extends TestCase
{
    use FakesFirebase, RefreshDatabase;

    private function register(User $user, string $device, string $bearer): void
    {
        $user->apiTokens()->firstOrCreate(['token_hash' => hash('sha256', $bearer)], ['name' => 't']);
        app('auth')->forgetGuards();
        $this->postJson('/api/mobile/push-token', ['token' => $device], ['Authorization' => "Bearer $bearer"])->assertOk();
    }

    private function message(): int
    {
        $c = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'name' => 'Rahim']);

        return $c->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => str_repeat('a', 300), 'status' => 'received'])->id;
    }

    public function test_new_message_queues_one_push_even_when_meta_repeats_it(): void
    {
        Queue::fake();
        Integration::upsertCredentials('whatsapp_cloud', 'W', ['phone_number_id' => '111'], true);
        $payload = ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '111'], 'messages' => [['from' => '8801712345678', 'id' => 'wamid.1', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'hi']]]]]]]]];

        app(InboundWhatsApp::class)->handle($payload);
        app(InboundWhatsApp::class)->handle($payload);

        Queue::assertPushed(SendInboxPush::class, 1);
    }

    public function test_only_inbox_users_are_notified_without_sender_or_text(): void
    {
        $this->firebase();
        $this->register($this->superAdmin(), $this->fcmToken('boss'), 'a');
        $this->register(User::factory()->create(), $this->fcmToken('other'), 'b');

        app()->call([new SendInboxPush($this->message()), 'handle']);

        $this->assertSame(['New inbox message'], $this->told('boss'));
        $this->assertSame([], $this->told('other'));
        $this->assertIsInt($this->pushes()[0]['data']['conversationId']);
        $this->assertStringNotContainsString('Rahim', json_encode($this->pushes()));
        $this->assertStringNotContainsString('aaaa', json_encode($this->pushes()));
    }

    public function test_dead_token_is_deleted(): void
    {
        $this->firebase(Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404));
        $this->register($this->superAdmin(), $this->fcmToken('gone'), 'a');

        app()->call([new SendInboxPush($this->message()), 'handle']);

        $this->assertSame(0, DB::table('push_tokens')->count());
    }

    public function test_logout_removes_the_token(): void
    {
        $this->register($this->superAdmin(), $this->fcmToken('x'), 'a');
        app('auth')->forgetGuards();
        $this->postJson('/api/mobile/auth/logout', [], ['Authorization' => 'Bearer a'])->assertOk();
        $this->assertSame(0, DB::table('push_tokens')->count());
    }

    public function test_device_moves_to_the_latest_login(): void
    {
        $first = $this->superAdmin();
        $second = User::factory()->create();
        $this->register($first, $this->fcmToken('x'), 'a');
        $this->register($second, $this->fcmToken('x'), 'b');

        $this->assertSame([$second->id], DB::table('push_tokens')->pluck('user_id')->all());
    }

    public function test_junk_token_is_rejected_and_me_says_whether_inbox_is_available(): void
    {
        $user = $this->superAdmin();
        $user->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'a')]);
        $headers = ['Authorization' => 'Bearer a'];

        $this->postJson('/api/mobile/push-token', ['token' => 'junk'], $headers)->assertStatus(422);
        $this->getJson('/api/mobile/auth/me', $headers)->assertJsonPath('user.inbox', false);
        Integration::upsertCredentials('whatsapp_cloud', 'W', ['phone_number_id' => '111'], true);
        $this->getJson('/api/mobile/auth/me', $headers)->assertJsonPath('user.inbox', true);
    }
}
