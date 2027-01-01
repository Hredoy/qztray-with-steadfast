<?php

namespace Tests\Feature\Sales;

use App\Models\Courier;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoiceFulfillmentHttpTest extends TestCase
{
    use RefreshDatabase;

    private function setupInvoice(string $status = 'fulfilling'): array
    {
        $this->actingAs(User::factory()->create());
        Courier::query()->update(['active' => true]);
        config(['services.pathao' => ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '9', 'base_url' => 'https://pathao.test']]);
        Http::fake([
            '*issue-token' => Http::response(['access_token' => 'tok']),
            '*aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'PX1', 'order_status' => 'Pending', 'delivery_fee' => 70]]),
            '*orders/PX1/info' => Http::response(['data' => ['order_status' => 'Delivered']]),
        ]);
        $v = ProductVariant::factory()->create();
        app(InventoryService::class)->move($v, 'purchase', 5, ['purchase', 1]);
        app(InventoryService::class)->reserve($v, 2);
        $inv = Invoice::create(['invoice_id' => 'H1', 'name' => 'A', 'phone' => '017', 'address' => 'D', 'cod' => 1, 'total' => 1]);
        $inv->forceFill(['fulfillment_status' => $status, 'stock_state' => 'reserved'])->save();
        InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => $v->id, 'name' => 'x', 'qty' => 2]);

        return [$inv, $v];
    }

    public function test_ship_books_through_driver_creates_shipment_and_deducts_stock(): void
    {
        [$inv, $v] = $this->setupInvoice();
        $this->post("/invoices/{$inv->id}/ship", [
            'courier_id' => Courier::where('code', 'pathao')->value('id'), 'cod_amount' => 900, 'cost' => 65,
            'options' => ['recipient_city' => 1, 'recipient_zone' => 2, 'item_weight' => 0.5],
        ])->assertSessionHas('success');

        $s = Shipment::firstOrFail();
        $this->assertSame('PX1', $s->consignment_id);
        $this->assertSame('900.00', $s->cod_amount);
        $this->assertSame('65.00', $s->cost);
        $this->assertSame('shipped', $inv->fresh()->fulfillment_status);
        $this->assertSame([3, 0], [StockLevel::forVariant($v)->on_hand, StockLevel::forVariant($v)->reserved]);
    }

    public function test_ship_rejected_before_booking_when_not_fulfilling(): void
    {
        [$inv] = $this->setupInvoice('confirmed');
        $this->post("/invoices/{$inv->id}/ship", ['courier_id' => Courier::where('code', 'pathao')->value('id'), 'cod_amount' => 1])
            ->assertSessionHas('error');
        $this->assertSame(0, Shipment::count());
        Http::assertNothingSent();
    }

    public function test_ship_validates_and_refuses_inactive_courier(): void
    {
        [$inv] = $this->setupInvoice();
        $this->post("/invoices/{$inv->id}/ship", [])->assertSessionHasErrors(['courier_id', 'cod_amount']);
        $c = Courier::where('code', 'pathao')->first();
        $c->update(['active' => false]);
        $this->post("/invoices/{$inv->id}/ship", ['courier_id' => $c->id, 'cod_amount' => 1])->assertStatus(422);
    }

    public function test_bulk_moves_what_it_can_and_prints_receipts(): void
    {
        [$inv] = $this->setupInvoice('confirmed');
        $done = Invoice::create(['invoice_id' => 'H2', 'name' => 'B', 'phone' => '018', 'address' => 'D', 'cod' => 1, 'total' => 1]);
        $done->forceFill(['fulfillment_status' => 'delivered'])->save();
        $ids = [$inv->id, $done->id];

        $this->post('/invoice-fulfillment/bulk', ['action' => 'start', 'ids' => $ids])->assertSessionHas('success')->assertSessionHas('error');
        $this->assertSame(['fulfilling', 'delivered'], [$inv->fresh()->fulfillment_status, $done->fresh()->fulfillment_status]);
        $this->post('/invoice-fulfillment/bulk', ['action' => 'cancel', 'ids' => $ids])->assertSessionHasErrors('action');

        $this->get('/invoice-receipts?'.http_build_query(['ids' => $ids]))->assertOk()->assertSee('INVOICE H1')->assertSee('INVOICE H2');
    }

    public function test_bulk_print_links_require_login(): void
    {
        foreach (['packaging-slips', 'logo-labels', 'invoice-receipts'] as $path) {
            $this->get("/{$path}?ids[]=1")->assertRedirect('/login');
        }
    }

    public function test_transitions_and_required_reason(): void
    {
        [$inv, $v] = $this->setupInvoice('confirmed');
        $this->post("/invoices/{$inv->id}/fulfillment/cancel", [])->assertSessionHasErrors('reason');
        $this->post("/invoices/{$inv->id}/fulfillment/deliver")->assertSessionHas('error'); // illegal from confirmed
        $this->post("/invoices/{$inv->id}/fulfillment/cancel", ['reason' => 'dup'])->assertSessionHas('success');
        $this->assertSame('cancelled', $inv->fresh()->fulfillment_status);
        $this->assertSame(0, StockLevel::forVariant($v)->reserved);
        $this->post("/invoices/{$inv->id}/fulfillment/bogus")->assertNotFound();
    }

    public function test_track_updates_shipment_and_show_exposes_props(): void
    {
        [$inv] = $this->setupInvoice();
        $s = Shipment::create(['invoice_id' => $inv->id, 'courier_id' => Courier::where('code', 'pathao')->value('id'), 'consignment_id' => 'PX1', 'tracking_code' => 'PX1', 'status' => 'in_transit']);
        $this->post("/shipments/{$s->id}/track")->assertSessionHas('success');
        $this->assertSame('delivered', $s->fresh()->status);

        $this->get("/invoices/{$inv->id}")->assertInertia(fn ($p) => $p->component('invoices/Show')
            ->where('fulfillment', 'fulfilling')->has('couriers', 3)->has('shipments', 1));
    }
}
