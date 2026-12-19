<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class InboxMarketingConsentTest extends TestCase
{
    use RefreshDatabase;

    private function url(InboxConversation $chat): string
    {
        return "/inbox/data/conversations/{$chat->id}/marketing";
    }

    private function chat(array $extra = []): InboxConversation
    {
        return InboxConversation::create($extra + ['channel' => 'whatsapp', 'external_id' => '1', 'phone' => '1', 'name' => 'Rahim', 'last_message_at' => now()]);
    }

    public function test_staff_can_record_and_clear_consent(): void
    {
        $chat = $this->chat();
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url($chat), ['opt_in' => true])->assertOk()
            ->assertJsonPath('conversation.marketing_opt_in', true)
            ->assertJsonPath('conversation.marketing_opt_in_source', 'staff');
        $this->assertNotNull($chat->fresh()->marketing_opt_in_at);
        $this->assertSame('staff', $chat->fresh()->marketing_opt_in_source);

        $this->putJson($this->url($chat), ['opt_in' => false])->assertOk()
            ->assertJsonPath('conversation.marketing_opt_in', false)
            ->assertJsonPath('conversation.marketing_opt_in_source', null);
        $this->assertNull($chat->fresh()->marketing_opt_in_at);
        $this->assertNull($chat->fresh()->marketing_opt_in_source);
    }

    public function test_consent_needs_inbox_use(): void
    {
        $chat = $this->chat();

        $this->actingAs(User::factory()->create())->putJson($this->url($chat), ['opt_in' => true])->assertForbidden();
        $this->assertNull($chat->fresh()->marketing_opt_in_at);
    }

    public function test_staff_opt_in_keeps_an_existing_delivery_form_record(): void
    {
        $at = now()->subDays(3)->startOfSecond();
        $chat = $this->chat(['marketing_opt_in_at' => $at, 'marketing_opt_in_source' => 'delivery_form']);
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url($chat), ['opt_in' => true])->assertOk()
            ->assertJsonPath('conversation.marketing_opt_in_source', 'delivery_form');

        $this->assertSame('delivery_form', $chat->fresh()->marketing_opt_in_source);
        $this->assertTrue($at->equalTo($chat->fresh()->marketing_opt_in_at));
    }

    public function test_clear_works_from_any_source(): void
    {
        $chat = $this->chat(['marketing_opt_in_at' => now(), 'marketing_opt_in_source' => 'delivery_form']);
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url($chat), ['opt_in' => false])->assertOk();

        $this->assertNull($chat->fresh()->marketing_opt_in_at);
        $this->assertNull($chat->fresh()->marketing_opt_in_source);
    }

    public function test_opt_in_must_be_a_boolean(): void
    {
        $chat = $this->chat();
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url($chat), [])->assertStatus(422);
        $this->putJson($this->url($chat), ['opt_in' => 'maybe'])->assertStatus(422);
        $this->putJson($this->url($chat), ['opt_in' => null])->assertStatus(422);
        $this->assertNull($chat->fresh()->marketing_opt_in_at);
    }

    public function test_conversation_json_carries_the_consent_keys(): void
    {
        $chat = $this->chat();
        $this->actingAs($this->superAdmin());

        $this->getJson("/inbox/data/conversations/{$chat->id}")->assertOk()
            ->assertJsonPath('conversation.marketing_opt_in', false)
            ->assertJsonPath('conversation.marketing_opt_in_source', null);
    }

    public function test_no_endpoint_sends_marketing(): void
    {
        $hits = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => stripos($r->uri().' '.$r->getName().' '.$r->getActionName(), 'marketing') !== false)
            ->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())
            ->values()->all();

        // Two matches: the same route group is loaded for web and mobile. A new marketing route must fail here on purpose.
        $this->assertEqualsCanonicalizing(
            ['PUT inbox/data/conversations/{conversation}/marketing', 'PUT api/mobile/inbox/conversations/{conversation}/marketing'],
            $hits,
        );
    }
}
