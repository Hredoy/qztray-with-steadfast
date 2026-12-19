<?php

namespace Tests\Feature\OrderNotes;

use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\InboxConversation;
use App\Models\OrderNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DraftOrderNoteTest extends TestCase
{
    use RefreshDatabase;

    private function draft(): OrderNote
    {
        $ext = uniqid();
        $chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => $ext, 'phone' => '8801712345678', 'name' => 'Rahim', 'last_message_at' => now()]);
        $customer = Customer::firstOrCreate(['phone' => '01712345678'], ['name' => 'Rahim']);

        return $customer->orderNotes()->create([
            'name' => 'Rahim', 'phone' => '01712345678', 'address' => '12 Road', 'product_list' => '',
            'paid' => 0, 'due' => 0, 'total' => 0, 'is_draft' => true, 'conversation_id' => $chat->id,
            'thana' => 'Dhanmondi', 'district' => 'Dhaka',
        ]);
    }

    private function payload(OrderNote $n, array $over = []): array
    {
        return $over + ['customer_id' => $n->customer_id, 'name' => 'Rahim', 'phone' => '01712345678', 'address' => '12 Road', 'product_list' => '', 'paid' => 0, 'due' => 0];
    }

    public function test_draft_is_listed_with_draft_flag(): void
    {
        $note = $this->draft();

        $this->actingAs(User::factory()->create())->get(route('order-notes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('order-notes/Index')
                ->where('orderNotes.data.0.id', $note->id)
                ->where('orderNotes.data.0.is_draft', true)
                ->where('orderNotes.data.0.conversation_id', $note->conversation_id));
    }

    public function test_saving_products_clears_draft(): void
    {
        $note = $this->draft();
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('order-notes.update', $note), $this->payload($note))->assertSessionHasNoErrors();
        $this->assertTrue($note->fresh()->is_draft);
        $this->assertSame('', $note->fresh()->product_list);

        $this->actingAs($user)->put(route('order-notes.update', $note), $this->payload($note, ['product_list' => 'Shirt x 2', 'due' => 500]))->assertSessionHasNoErrors();
        $this->assertFalse($note->fresh()->is_draft);
        $this->assertSame($note->conversation_id, $note->fresh()->conversation_id);
    }

    public function test_thana_and_district_are_saved_and_shown(): void
    {
        $note = $this->draft();
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('order-notes.update', $note), $this->payload($note, ['thana' => 'Mirpur', 'district' => 'Dhaka North']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_notes', ['id' => $note->id, 'thana' => 'Mirpur', 'district' => 'Dhaka North']);

        $this->actingAs($user)->post(route('order-notes.store'), $this->payload($note, ['product_list' => 'Shirt', 'thana' => 'Savar', 'district' => 'Dhaka']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_notes', ['product_list' => 'Shirt', 'thana' => 'Savar', 'district' => 'Dhaka']);

        $this->actingAs($user)->get(route('order-notes.show', $note))
            ->assertInertia(fn (Assert $p) => $p->where('orderNote.thana', 'Mirpur')->where('orderNote.district', 'Dhaka North')->where('orderNote.is_draft', true));
    }

    public function test_existing_order_note_flow_is_unchanged(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('order-notes.store'), ['name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka', 'product_list' => 'Shirt x 2', 'paid' => 100, 'due' => 50])->assertSessionHasNoErrors();
        $note = OrderNote::firstOrFail();
        $this->assertFalse($note->is_draft);
        $this->assertNull($note->thana);

        $this->actingAs($user)->post(route('order-notes.convert', $note))->assertRedirectToRoute('invoices.show', $note->fresh()->invoice_id);
        $this->assertDatabaseHas('invoices', ['order_note_id' => $note->id, 'cod' => '50.00', 'total' => '150.00']);
    }

    public function test_new_classic_note_without_product_list_still_fails(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('order-notes.store'), ['name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka', 'paid' => 0, 'due' => 0])
            ->assertSessionHasErrors('product_list');
        $this->assertDatabaseCount('order_notes', 0);
    }

    public function test_classic_note_cannot_be_updated_with_empty_product_list(): void
    {
        $c = Customer::create(['name' => 'R', 'phone' => '01711111111']);
        $note = $c->orderNotes()->create(['name' => 'R', 'phone' => '01711111111', 'address' => 'D', 'product_list' => 'Shirt', 'paid' => 0, 'due' => 0, 'total' => 0]);

        $this->actingAs(User::factory()->create())->put(route('order-notes.update', $note), $this->payload($note, ['phone' => '01711111111']))->assertSessionHasErrors('product_list');
    }

    public function test_draft_with_empty_product_list_is_refused_for_convert(): void
    {
        $note = $this->draft();

        $this->actingAs(User::factory()->create())->post(route('order-notes.convert', $note))->assertSessionHasErrors('product_list');
        $this->assertNull($note->fresh()->invoice_id);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_mobile_api_returns_new_fields(): void
    {
        $u = User::factory()->create();
        ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->withToken('tok');
        $note = $this->draft();

        $this->getJson("/api/mobile/order-notes/{$note->id}")->assertOk()
            ->assertJsonPath('data.is_draft', true)->assertJsonPath('data.conversation_id', $note->conversation_id)
            ->assertJsonPath('data.thana', 'Dhanmondi')->assertJsonPath('data.district', 'Dhaka');

        $this->putJson("/api/mobile/order-notes/{$note->id}", $this->payload($note, ['product_list' => 'Shirt', 'thana' => 'Mirpur', 'district' => 'Dhaka N']))->assertOk()
            ->assertJsonPath('data.is_draft', false)->assertJsonPath('data.thana', 'Mirpur');

        $this->postJson('/api/mobile/order-notes', ['name' => 'K', 'phone' => '01899999999', 'address' => 'D', 'product_list' => 'X', 'paid' => 1, 'due' => 1, 'thana' => 'Savar', 'district' => 'Dhaka'])
            ->assertCreated()->assertJsonPath('data.thana', 'Savar')->assertJsonPath('data.is_draft', false);

        $d = $this->draft();
        $this->postJson("/api/mobile/order-notes/{$d->id}/convert")->assertStatus(422);
    }
}
