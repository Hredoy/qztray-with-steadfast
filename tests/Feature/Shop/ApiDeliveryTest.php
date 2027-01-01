<?php

namespace Tests\Feature\Shop;

use App\Models\InboxConversation;
use App\Models\OrderNote;
use App\Services\Inbox\DeliveryRequestService;

class ApiDeliveryTest extends ApiTestCase
{
    public function test_a_delivery_link_works_once_and_shows_nothing(): void
    {
        $chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'phone' => '8801712345678', 'name' => 'Rahim', 'last_inbound_at' => now(), 'last_message_at' => now()]);
        $token = basename(app(DeliveryRequestService::class)->issue($chat, $this->superAdmin()));
        $form = ['name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram', 'marketing_opt_in' => true];

        $this->api('GET', "delivery/$token")->assertNoContent();
        $this->api('POST', "delivery/$token", ['phone' => '12'] + $form)->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->api('POST', "delivery/$token", $form)->assertCreated();
        $this->assertSame(1, OrderNote::count());
        $this->api('GET', "delivery/$token")->assertNotFound();
        $this->api('POST', "delivery/$token", $form)->assertNotFound();
        $this->api('GET', 'delivery/nonsense')->assertNotFound();
    }

    public function test_guessing_links_is_limited(): void
    {
        foreach (range(1, 30) as $i) {
            $this->api('GET', "delivery/guess-$i")->assertNotFound();
        }
        $this->api('GET', 'delivery/one-more')->assertStatus(429);
    }
}
