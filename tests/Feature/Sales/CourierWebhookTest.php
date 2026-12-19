<?php

namespace Tests\Feature\Sales;

use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function shipped(): Invoice
    {
        config(['services.pathao' => ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'base_url' => 'https://pathao.test']]);
        Cache::forget('pathao_courier_access_token');
        $invoice = Invoice::create(['invoice_id' => 'W1', 'name' => 'A', 'phone' => '017', 'address' => 'D', 'cod' => 1, 'total' => 1]);
        $invoice->forceFill(['fulfillment_status' => 'shipped', 'stock_state' => 'none', 'courier' => 'pathao', 'pathao_consignment_id' => 'PX1'])->save();

        return $invoice;
    }

    private function hook(Invoice $invoice, string $courierSays, array $claim): Invoice
    {
        Http::fake(['*issue-token' => Http::response(['access_token' => 'tok']), '*orders/PX1/info' => Http::response(['data' => ['order_status' => $courierSays]])]);
        $this->postJson('/api/webhooks/pathao', ['consignment_id' => 'PX1'] + $claim)->assertStatus(202);

        return $invoice->fresh();
    }

    public function test_forged_delivered_does_not_move_the_invoice(): void
    {
        $fresh = $this->hook($this->shipped(), 'In Transit', ['event' => 'order.delivered', 'order_status' => 'Delivered']);

        $this->assertSame('In Transit', $fresh->delivery_status);
        $this->assertSame('shipped', $fresh->fulfillment_status);
    }

    public function test_delivery_confirmed_by_courier_moves_the_invoice(): void
    {
        $this->assertSame('delivered', $this->hook($this->shipped(), 'Delivered', ['event' => 'order.delivered'])->fulfillment_status);
    }

    public function test_return_event_needs_courier_agreement(): void
    {
        $fresh = $this->hook($this->shipped(), 'Return', ['event' => 'order.returned']);

        $this->assertSame('returned', $fresh->fulfillment_status);
    }

    public function test_unreachable_courier_changes_nothing(): void
    {
        $invoice = $this->shipped();
        Http::fake(['*' => Http::response([], 500)]);
        $this->postJson('/api/webhooks/pathao', ['consignment_id' => 'PX1', 'event' => 'order.delivered'])->assertStatus(202);

        $this->assertNull($invoice->fresh()->delivery_status);
        $this->assertSame('shipped', $invoice->fresh()->fulfillment_status);
    }
}
