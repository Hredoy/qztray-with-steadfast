<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SaleQuotation;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Sales\SaleQuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleQuotationTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $stock, float $price = 100, string $sku = 'T1'): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => $sku, 'sale_price' => $price, 'last_cost' => 60, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function payload(array $items, array $extra = []): array
    {
        return array_merge(['name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka', 'items' => $items], $extra);
    }

    private function line(ProductVariant $v, int $qty = 2, array $extra = []): array
    {
        return $extra + ['product_variant_id' => $v->id, 'name' => 'Tee M', 'sku' => $v->sku, 'qty' => $qty, 'unit_price' => 100];
    }

    private function make(array $items, array $extra = []): SaleQuotation
    {
        $this->actingAs(User::factory()->create(['id' => 1]));
        $this->post(route('sale-quotations.store'), $this->payload($items, $extra))->assertRedirect();

        return SaleQuotation::with('items')->firstOrFail();
    }

    public function test_transition_rules(): void
    {
        $this->assertTrue(SaleQuotationService::canTransition('draft', 'sent'));
        $this->assertTrue(SaleQuotationService::canTransition('sent', 'accepted'));
        $this->assertFalse(SaleQuotationService::canTransition('draft', 'converted'));
        $this->assertFalse(SaleQuotationService::canTransition('sent', 'draft'));
        foreach (['rejected', 'expired', 'converted'] as $end) {
            $this->assertSame([], SaleQuotationService::TRANSITIONS[$end]);
        }
    }

    public function test_create_snapshots_totals_and_pages_render(): void
    {
        $v = $this->variant(5);
        $q = $this->make([$this->line($v, 2, ['discount' => 20])], ['delivery_charge' => 30]);

        $this->assertMatchesRegularExpression('/^SQ-\d{6}0001$/', $q->number);
        $this->assertSame('draft', $q->status);
        $this->assertEquals(210.00, $q->grand_total); // 200 - 20 + 30
        $this->get(route('sale-quotations.index'))->assertOk()->assertInertia(fn ($p) => $p->component('sale-quotations/Index'));
        $this->get(route('sale-quotations.create'))->assertOk()->assertInertia(fn ($p) => $p->component('sale-quotations/Form'));
        $this->get(route('sale-quotations.edit', $q))->assertOk();
        $this->get(route('sale-quotations.show', $q))->assertOk()
            ->assertInertia(fn ($p) => $p->component('sale-quotations/Show')->where('can_convert', true)->where('whatsapp_url', fn ($u) => str_contains($u, 'wa.me/8801711111111')));
        $this->get(route('sale-quotations.pdf', $q))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_status_change_and_invalid_transition(): void
    {
        $q = $this->make([$this->line($this->variant(5))]);
        $this->post(route('sale-quotations.status', $q), ['status' => 'sent'])->assertSessionHasNoErrors();
        $this->assertSame('sent', $q->fresh()->status);
        $this->post(route('sale-quotations.status', $q), ['status' => 'rejected']);
        $this->post(route('sale-quotations.status', $q), ['status' => 'sent'])->assertSessionHasErrors('status');
        $this->get(route('sale-quotations.edit', $q))->assertForbidden();
    }

    public function test_convert_reserves_stock_links_invoice_and_is_idempotent(): void
    {
        $v = $this->variant(5);
        $q = $this->make([$this->line($v, 2)]);

        $this->post(route('sale-quotations.convert', $q))->assertRedirect();
        $q->refresh();
        $inv = Invoice::with('items')->firstOrFail();
        $this->assertSame('converted', $q->status);
        $this->assertSame($inv->id, $q->converted_invoice_id);
        $this->assertSame(1, $inv->items->count());
        $this->assertEquals(200, $inv->grand_total);
        $this->assertSame([5, 2], [StockLevel::first()->on_hand, StockLevel::first()->reserved]);

        $this->post(route('sale-quotations.convert', $q))->assertRedirect(route('invoices.show', $inv));
        $this->assertSame(1, Invoice::count());
        $this->assertSame(2, (int) StockLevel::first()->reserved);
    }

    public function test_convert_respects_enforce_flag(): void
    {
        $v = $this->variant(1);
        $q = $this->make([$this->line($v, 3)]);

        config(['features.inventory_enforce' => true]);
        $this->post(route('sale-quotations.convert', $q))->assertSessionHasErrors();
        $this->assertSame('draft', $q->fresh()->status);
        $this->assertSame(0, Invoice::count());

        config(['features.inventory_enforce' => false]);
        $this->post(route('sale-quotations.convert', $q))->assertRedirect();
        $this->assertSame('converted', $q->fresh()->status);
        $this->assertSame(1, (int) StockLevel::first()->reserved); // only what exists is reserved, shortfall logged
    }

    public function test_free_text_line_blocks_convert(): void
    {
        $q = $this->make([['product_variant_id' => null, 'name' => 'Some shirt', 'qty' => 1, 'unit_price' => 500]]);
        $this->post(route('sale-quotations.convert', $q))->assertSessionHasErrors('items');
    }

    public function test_old_order_note_pages_redirect_only_when_flag_on(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/order-notes')->assertOk();
        config(['features.sales.quotations' => true]);
        $this->get('/order-notes')->assertRedirect('/sale-quotations');
    }

    public function test_migrate_order_notes_command(): void
    {
        $v = $this->variant(5, 100, 'SHIRT-1');
        $c = Customer::create(['name' => 'Rahim', 'phone' => '01711111111']);
        $base = ['customer_id' => $c->id, 'name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka', 'paid' => 0, 'due' => 300, 'total' => 300];
        $parsed = OrderNote::create($base + ['product_list' => "SHIRT-1 x 2\n1 x Tee M"]);
        $free = OrderNote::create($base + ['product_list' => 'two blue panjabi, size L']);
        $inv = Invoice::create(['name' => 'x', 'phone' => '1', 'address' => 'x', 'delivery_type' => 2, 'invoice_id' => 'SI-1', 'wgt' => '0.1', 'cod' => 0, 'total' => 300, 'instruction' => 'x']);
        $done = OrderNote::create($base + ['product_list' => 'unparseable', 'invoice_id' => $inv->id]);

        $this->artisan('erp:migrate-order-notes')->assertExitCode(2);
        $this->artisan('erp:migrate-order-notes --dry-run')->assertExitCode(0);
        $this->assertSame(0, SaleQuotation::count());

        $this->artisan('erp:migrate-order-notes --apply')->assertExitCode(0);
        $this->artisan('erp:migrate-order-notes --apply')->assertExitCode(0); // idempotent
        $this->assertSame(3, SaleQuotation::count());

        $a = SaleQuotation::where('order_note_id', $parsed->id)->with('items')->first();
        $this->assertSame('draft', $a->status);
        $this->assertSame([3, $v->id], [$a->items->sum('qty'), $a->items[0]->product_variant_id]);
        $this->assertEquals(300, $a->grand_total);

        $b = SaleQuotation::where('order_note_id', $free->id)->with('items')->first();
        $this->assertNull($b->items[0]->product_variant_id);
        $this->assertSame('two blue panjabi, size L', $b->items[0]->name);
        $this->assertEquals(300, $b->grand_total);

        $c2 = SaleQuotation::where('order_note_id', $done->id)->first();
        $this->assertSame(['converted', $inv->id], [$c2->status, $c2->converted_invoice_id]);
        $this->assertSame(3, OrderNote::count()); // legacy rows untouched
    }
}
