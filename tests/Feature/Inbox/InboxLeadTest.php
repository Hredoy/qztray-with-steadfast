<?php

namespace Tests\Feature\Inbox;

use App\Models\Customer;
use App\Models\InboxConversation;
use App\Services\Inbox\InboundWhatsApp;
use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxLeadTest extends TestCase
{
    use RefreshDatabase;

    private function chat(string $waId = '8801712345678'): InboxConversation
    {
        return InboxConversation::create(['channel' => 'whatsapp', 'external_id' => $waId, 'phone' => $waId, 'name' => 'Rahim']);
    }

    public function test_lead_status_and_note_are_saved_and_removed(): void
    {
        $c = $this->chat();
        $this->actingAs($this->superAdmin());

        $this->putJson("/inbox/data/conversations/{$c->id}/lead", ['lead_status' => 'interested', 'lead_note' => 'wants two'])
            ->assertOk()->assertJsonPath('conversation.lead_status', 'interested')->assertJsonPath('conversation.lead_note', 'wants two');
        $this->putJson("/inbox/data/conversations/{$c->id}/lead", ['lead_status' => null])->assertJsonPath('conversation.lead_status', null);
        $this->putJson("/inbox/data/conversations/{$c->id}/lead", ['lead_status' => 'hot'])->assertStatus(422);
    }

    public function test_existing_customer_is_linked_by_phone(): void
    {
        $customer = Customer::create(['name' => 'Old Rahim', 'phone' => '01712345678']);
        Integration::upsertCredentials('whatsapp_cloud', 'W', ['phone_number_id' => '111'], true);

        app(InboundWhatsApp::class)->handle(['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'messages' => [['from' => '8801712345678', 'id' => 'wamid.1', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'hi']]],
        ]]]]]]);

        $this->assertSame($customer->id, InboxConversation::sole()->customer_id);
    }

    public function test_create_customer_reuses_an_existing_match(): void
    {
        $c = $this->chat();
        $this->actingAs($this->superAdmin());

        $this->postJson("/inbox/data/conversations/{$c->id}/customer")->assertOk()->assertJsonPath('conversation.customer.name', 'Rahim');
        $this->postJson("/inbox/data/conversations/{$c->id}/customer")->assertOk();
        $this->assertSame(1, Customer::count());
    }

    public function test_new_customer_phone_is_local_for_bangladesh(): void
    {
        $bd = $this->chat();
        $other = $this->chat('447911123456');
        $this->actingAs($this->superAdmin());

        $this->postJson("/inbox/data/conversations/{$bd->id}/customer", ['name' => 'R']);
        $this->postJson("/inbox/data/conversations/{$other->id}/customer");

        $this->assertSame('01712345678', $bd->fresh()->customer->phone);
        $this->assertSame('+447911123456', $other->fresh()->customer->phone);
    }
}
