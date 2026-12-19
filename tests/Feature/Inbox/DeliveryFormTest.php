<?php

namespace Tests\Feature\Inbox;

use App\Jobs\SendInboxPush;
use App\Models\Customer;
use App\Models\DeliveryRequest;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Integration;
use App\Models\OrderNote;
use App\Services\Inbox\DeliveryRequestException;
use App\Services\Inbox\DeliveryRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeliveryFormTest extends TestCase
{
    use RefreshDatabase;

    private InboxConversation $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // the new page is not in the prebuilt manifest
        Integration::upsertCredentials('whatsapp_cloud', 'WhatsApp Cloud API', [
            'access_token' => 'T', 'phone_number_id' => '111', 'business_account_id' => '222', 'app_secret' => 's', 'verify_token' => 'v',
        ], true);
        $this->chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'phone' => '8801712345678', 'name' => 'Rahim', 'last_inbound_at' => now(), 'last_message_at' => now()]);
    }

    private function link(): string
    {
        return app(DeliveryRequestService::class)->issue($this->chat, $this->superAdmin());
    }

    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH);
    }

    private function valid(array $over = []): array
    {
        return $over + ['name' => 'Karim', 'phone' => '01812345678', 'address' => '12 Road', 'thana' => 'Dhanmondi', 'district' => 'Dhaka'];
    }

    public function test_staff_sends_link_as_a_normal_reply(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->actingAs($this->superAdmin())->postJson("/inbox/data/conversations/{$this->chat->id}/delivery-form")
            ->assertCreated()->assertJsonPath('message.status', 'sent');

        $body = InboxMessage::where('direction', 'out')->firstOrFail()->body;
        $this->assertMatchesRegularExpression('#^Please fill your delivery details here: '.preg_quote(url('/d'), '#').'/'.'[A-Za-z0-9]{48}$#', $body);
        $token = substr($body, -48);
        $row = DeliveryRequest::firstOrFail();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertEqualsWithDelta(72, now()->diffInHours($row->expires_at), 1);
        Http::assertSentCount(1);
    }

    public function test_send_refused_outside_window_and_nothing_goes_to_meta(): void
    {
        Http::fake();
        $this->chat->update(['last_inbound_at' => now()->subHours(25)]);
        $this->actingAs($this->superAdmin())->postJson("/inbox/data/conversations/{$this->chat->id}/delivery-form")->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(0, DeliveryRequest::count());
        $this->assertSame(0, InboxMessage::count());
    }

    public function test_failed_send_leaves_no_usable_link(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'nope']], 400)]);
        $this->actingAs($this->superAdmin())->postJson("/inbox/data/conversations/{$this->chat->id}/delivery-form")
            ->assertCreated()->assertJsonPath('message.status', 'failed');
        $this->assertSame(0, DeliveryRequest::count());
    }

    public function test_send_needs_inbox_use(): void
    {
        $this->actingAs(\App\Models\User::factory()->create())->postJson("/inbox/data/conversations/{$this->chat->id}/delivery-form")->assertForbidden();
    }

    public function test_valid_submission_creates_one_draft_customer_and_note_message(): void
    {
        Queue::fake();
        $path = $this->path($this->link());
        $this->get($path)->assertOk()->assertInertia(fn ($p) => $p->component('delivery/Form')->where('state', 'form'));

        $this->post($path, $this->valid())->assertRedirect($path);

        $note = OrderNote::firstOrFail();
        $this->assertTrue($note->is_draft);
        $this->assertSame($this->chat->id, $note->conversation_id);
        $this->assertSame(['Dhanmondi', 'Dhaka', '12 Road', ''], [$note->thana, $note->district, $note->address, $note->product_list]);
        $this->assertSame(0.0, (float) $note->total);
        $this->assertSame(1, Customer::count());
        $this->assertSame($note->customer_id, $this->chat->fresh()->customer_id);

        $m = InboxMessage::where('direction', 'in')->firstOrFail();
        $this->assertSame("Delivery details received — draft order #{$note->id}", $m->body);
        $this->assertSame('received', $m->status);
        $this->assertSame(1, $this->chat->fresh()->unread_count);
        Queue::assertPushed(SendInboxPush::class);
        $this->get($path)->assertInertia(fn ($p) => $p->where('state', 'done'));
    }

    public function test_second_use_of_the_same_link_is_rejected(): void
    {
        $path = $this->path($this->link());
        $this->post($path, $this->valid())->assertRedirect($path);
        $this->flushSession();
        $this->post($path, $this->valid())->assertNotFound();

        $this->assertSame(1, OrderNote::count());
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, InboxMessage::where('direction', 'in')->count());
        $this->expectException(DeliveryRequestException::class);
        app(DeliveryRequestService::class)->submit(substr($path, 3), $this->valid());
    }

    public function test_expired_link_is_rejected(): void
    {
        $path = $this->path($this->link());
        DeliveryRequest::query()->update(['expires_at' => now()->subMinute()]);

        $this->get($path)->assertNotFound();
        $this->post($path, $this->valid())->assertNotFound();
        $this->assertSame(0, OrderNote::count());
    }

    public function test_tampered_token_is_404(): void
    {
        $path = $this->path($this->link());
        $this->get(substr($path, 0, -1).'x')->assertNotFound();
        $this->get('/d/short')->assertNotFound()->assertInertia(fn ($p) => $p->where('state', 'invalid'));
    }

    public function test_name_phone_address_thana_district_are_required(): void
    {
        $path = $this->path($this->link());
        $this->post($path, [])->assertSessionHasErrors(['name', 'phone', 'address', 'thana', 'district']);
        $this->assertSame(0, OrderNote::count());
    }

    public function test_phone_must_be_valid_and_reuses_an_existing_customer(): void
    {
        $existing = Customer::create(['name' => 'Old', 'phone' => '01812345678']);
        $path = $this->path($this->link());

        $this->post($path, $this->valid(['phone' => '12ab']))->assertSessionHasErrors('phone');
        $this->post($path, $this->valid(['phone' => '+880 1812-345678']))->assertRedirect($path);

        $this->assertSame($existing->id, OrderNote::firstOrFail()->customer_id);
        $this->assertSame(1, Customer::count());
    }

    public function test_opt_in_only_when_ticked(): void
    {
        $path = $this->path($this->link());
        $this->post($path, $this->valid())->assertRedirect($path);
        $this->assertNull($this->chat->fresh()->marketing_opt_in_at);

        $path = $this->path($this->link());
        $this->post($path, $this->valid(['marketing_opt_in' => true]))->assertRedirect($path);
        $this->assertNotNull($this->chat->fresh()->marketing_opt_in_at);
        $this->assertSame('delivery_form', $this->chat->fresh()->marketing_opt_in_source);
    }

    public function test_honeypot_creates_nothing_but_looks_like_success(): void
    {
        $path = $this->path($this->link());
        $this->post($path, $this->valid(['website' => 'http://spam']))->assertRedirect($path);

        $this->assertSame(0, OrderNote::count());
        $this->assertSame(0, Customer::count());
        $this->assertNull(DeliveryRequest::firstOrFail()->used_at);
    }

    public function test_form_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/d/nope')->assertNotFound();
        }
        $this->get('/d/nope')->assertStatus(429);
    }

    public function test_public_page_shows_no_customer_data(): void
    {
        $this->chat->update(['name' => 'Secret Rahim']);
        $path = $this->path($this->link());

        $res = $this->get($path)->assertOk();
        $res->assertInertia(fn ($p) => $p->where('state', 'form'));
        $props = $res->viewData('page')['props'];
        $this->assertSame('form', $props['state']);
        $this->assertNull($props['auth']['user']);
        $this->assertEmpty(array_diff(array_keys($props), ['state', 'errors', 'auth', 'name', 'locale', 'availableLocales', 'flags', 'inbox', 'inboxUnread', 'can', 'stockUnverified', 'sidebarOpen', 'flash']), 'unexpected page props: '.implode(',', array_keys($props)));
        $res->assertDontSee('Secret Rahim')->assertDontSee('8801712345678');
    }
}
