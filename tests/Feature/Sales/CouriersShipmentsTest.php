<?php

namespace Tests\Feature\Sales;

use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Shipment;
use App\Services\Couriers\CourierRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CouriersShipmentsTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $a = []): Invoice
    {
        static $n = 0;

        return Invoice::create($a + ['invoice_id' => 'T'.++$n, 'name' => 'A', 'phone' => '017', 'address' => 'Dhaka', 'cod' => 500, 'total' => 500]);
    }

    public function test_seeded_couriers(): void
    {
        $this->assertSame(['carrybee', 'pathao', 'steadfast'], Courier::orderBy('code')->pluck('code')->all());
    }

    public function test_backfill_dry_run_writes_nothing_and_apply_is_idempotent_and_maps_status(): void
    {
        $this->invoice(['stead_fast_id' => '1', 'courier' => 'steadfast', 'delivery_status' => 'delivered']);
        $this->invoice(['stead_fast_id' => '2', 'courier' => 'steadfast', 'delivery_status' => 'cancelled']);
        $this->invoice(['pathao_consignment_id' => 'P1', 'courier' => 'pathao', 'delivery_status' => 'Pending', 'pathao_meta' => ['delivery_fee' => 80]]);
        $this->invoice(); // no booking
        $before = Invoice::orderBy('id')->get()->toArray();

        $this->artisan('erp:backfill-shipments --dry-run')->assertExitCode(0);
        $this->assertSame(0, Shipment::count());

        $this->artisan('erp:backfill-shipments --apply')->assertExitCode(0);
        $this->artisan('erp:backfill-shipments --apply')->assertExitCode(0);

        $this->assertSame(3, Shipment::count());
        $this->assertSame(['cancelled', 'delivered', 'in_transit'], Shipment::orderBy('status')->pluck('status')->all());
        $this->assertSame('80.00', Shipment::where('consignment_id', 'P1')->value('cost'));
        $this->assertSame($before, Invoice::orderBy('id')->get()->toArray());
    }

    public function test_pathao_driver_wraps_existing_booking_and_creates_shipment(): void
    {
        config(['services.pathao' => ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '9', 'base_url' => 'https://pathao.test']]);
        Http::fake([
            '*issue-token' => Http::response(['access_token' => 'tok']),
            '*aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'PX1', 'order_status' => 'Pending', 'delivery_fee' => 70]]),
        ]);
        $invoice = $this->invoice();

        $shipment = app(CourierRegistry::class)->forCode('pathao')->book($invoice, ['recipient_city' => 1, 'recipient_zone' => 2, 'item_weight' => 0.5]);

        $this->assertSame('PX1', $shipment->consignment_id);
        $this->assertSame('in_transit', $shipment->status);
        $this->assertSame('500.00', $shipment->cod_amount);
        $this->assertSame('PX1', $invoice->fresh()->pathao_consignment_id);
        $this->assertSame('pathao', $invoice->fresh()->courier);
    }
}
