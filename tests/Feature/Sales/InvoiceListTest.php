<?php

namespace Tests\Feature\Sales;

use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceListTest extends TestCase
{
    use RefreshDatabase;

    private function inv(string $no, array $x = []): Invoice
    {
        $i = (new Invoice)->forceFill($x + ['invoice_id' => $no, 'name' => 'N'.$no, 'phone' => '01'.$no, 'address' => 'a', 'delivery_type' => 2, 'cod' => 0, 'total' => '100']); $i->save();

        return $i;
    }

    private function seedInvoices(): void
    {
        $c = Customer::create(['name' => 'Karim', 'phone' => '0199']);
        $this->inv('A1', ['fulfillment_status' => 'confirmed', 'payment_status' => 'unpaid', 'courier' => 'pathao', 'customer_id' => $c->id]);
        $b = $this->inv('B2', ['fulfillment_status' => 'delivered', 'payment_status' => 'paid', 'grand_total' => 100, 'paid_amount' => 100, 'due_amount' => 0]);
        $b->forceFill(['created_at' => '2026-01-05'])->save();
        $this->inv('C3', ['payment_status' => 'unpaid']); // legacy: no fulfillment_status
    }

    private function ids(array $q): array
    {
        $this->actingAs(User::factory()->create());

        return collect($this->get(route('invoices.index', $q))->assertOk()->viewData('page')['props']['invoices']['data'])->pluck('invoice_id')->sort()->values()->all();
    }

    public function test_web_filters(): void
    {
        $this->seedInvoices();
        $this->assertSame(['A1', 'B2', 'C3'], $this->ids([]));
        $this->assertSame(['A1'], $this->ids(['fulfillment' => 'confirmed']));
        $this->assertSame(['C3'], $this->ids(['fulfillment' => 'legacy']));
        $this->assertSame(['B2'], $this->ids(['payment' => 'paid']));
        $this->assertSame(['A1'], $this->ids(['courier' => 'pathao']));
        $this->assertSame(['B2'], $this->ids(['from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertSame(['A1'], $this->ids(['customer_id' => Customer::first()->id]));
        $this->assertSame(['C3'], $this->ids(['search' => 'C3']));
    }

    public function test_mobile_list_keeps_old_fields_and_adds_new_ones(): void
    {
        $this->seedInvoices();
        ApiToken::create(['user_id' => User::factory()->create()->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $b = Invoice::where('invoice_id', 'B2')->first();
        InvoiceItem::create(['invoice_id' => $b->id, 'name' => 'Tee', 'sku' => 'T', 'qty' => 1, 'unit_price' => 100, 'line_total' => 100]);

        $r = $this->withToken('tok')->getJson('/api/mobile/invoices?payment=paid')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_id', 'B2')
            ->assertJsonPath('data.0.total', 100)
            ->assertJsonPath('data.0.grand_total', 100)
            ->assertJsonPath('data.0.paid', 100)
            ->assertJsonPath('data.0.due', 0)
            ->assertJsonPath('data.0.fulfillment_status', 'delivered')
            ->assertJsonPath('data.0.items.0.sku', 'T')
            ->assertJsonPath('data.0.shipments', []);
        $this->assertArrayHasKey('print_urls', $r->json('data.0'));
        $this->withToken('tok')->getJson('/api/mobile/invoices?fulfillment=confirmed')->assertJsonCount(1, 'data');
        $this->withToken('tok')->getJson("/api/mobile/invoices/{$b->id}")->assertJsonPath('data.items.0.name', 'Tee');
    }
}
