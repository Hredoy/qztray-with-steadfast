<?php

namespace Tests\Feature\Inbox;

use App\Models\Customer;
use App\Models\DeliveryRequest;
use App\Models\InboxConversation;
use App\Models\OrderNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_columns_exist_and_old_order_notes_are_not_drafts(): void
    {
        $customer = Customer::create(['name' => 'Rahim', 'phone' => '01711111111']);
        $note = OrderNote::create(['customer_id' => $customer->id, 'name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka'])->fresh();

        $this->assertFalse($note->is_draft);
        $this->assertSame('', $note->product_list);
        $this->assertNull($note->conversation_id);
        $this->assertNull($note->thana);

        $conv = InboxConversation::create([
            'channel' => 'messenger', 'external_id' => 'p1', 'followup_at' => '2026-12-25',
            'marketing_opt_in_at' => now(), 'marketing_opt_in_source' => 'delivery_form',
        ])->fresh();
        $this->assertSame('2026-12-25', $conv->followup_at->toDateString());
        $this->assertNotNull($conv->marketing_opt_in_at);

        $draft = OrderNote::create([
            'customer_id' => $customer->id, 'name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka',
            'thana' => 'Mirpur', 'district' => 'Dhaka', 'conversation_id' => $conv->id, 'is_draft' => true,
        ])->fresh();
        $this->assertTrue($draft->is_draft);
        $this->assertTrue($draft->conversation->is($conv));

        $req = DeliveryRequest::create(['conversation_id' => $conv->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()])->fresh();
        $this->assertTrue($req->conversation->is($conv));
        $this->assertNull($req->used_at);
        $this->assertTrue($req->expires_at->isFuture());
    }
}
