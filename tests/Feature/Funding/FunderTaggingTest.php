<?php

namespace Tests\Feature\Funding;

use App\Models\Funder;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\User;
use App\Services\Funding\FunderTagging;
use App\Services\PurchaseReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunderTaggingTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, ?int $funderId = null): ProductVariant
    {
        $p = Product::create(['name' => $name, 'funder_id' => $funderId]);

        return $p->variants()->create(['sku' => $name.'-1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
    }

    private function line(ProductVariant $v): InvoiceItem
    {
        $inv = Invoice::firstOrCreate(['name' => 'Cust']);

        return InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => $v->id, 'name' => 'x']);
    }

    public function test_invoice_item_snapshots_product_funder(): void
    {
        $inv = Funder::oldInvestor();
        $item = $this->line($this->variant('A', $inv->id));

        $this->assertSame($inv->id, $item->funder_id);
    }

    public function test_invoice_item_without_variant_falls_back_to_owner(): void
    {
        $item = InvoiceItem::create(['invoice_id' => Invoice::create(['name' => 'C'])->id, 'name' => 'Custom']);
        $this->assertSame(Funder::owner()->id, $item->funder_id);

        $untagged = $this->line($this->variant('B'));
        $this->assertSame(Funder::owner()->id, $untagged->funder_id);
    }

    public function test_retag_without_update_keeps_past_lines(): void
    {
        $owner = Funder::owner();
        $inv = Funder::oldInvestor();
        $v = $this->variant('A', $owner->id);
        $past = $this->line($v);

        $changed = app(FunderTagging::class)->assignProducts([$v->product_id], $inv->id, false);

        $this->assertSame(1, $changed);
        $this->assertSame($inv->id, $v->product->fresh()->funder_id);
        $this->assertSame($owner->id, $past->fresh()->funder_id);
        $this->assertSame($inv->id, $this->line($v)->funder_id);
    }

    public function test_retag_with_update_changes_only_that_products_past_lines(): void
    {
        $owner = Funder::owner();
        $inv = Funder::oldInvestor();
        $a = $this->variant('A', $owner->id);
        $b = $this->variant('B', $owner->id);
        $la = $this->line($a);
        $lb = $this->line($b);

        app(FunderTagging::class)->assignProducts([$a->product_id], $inv->id, true);

        $this->assertSame($inv->id, $la->fresh()->funder_id);
        $this->assertSame($owner->id, $lb->fresh()->funder_id);
        $this->assertSame($owner->id, $b->product->fresh()->funder_id);
    }

    public function test_receiving_purchase_retags_only_its_products(): void
    {
        $this->actingAs(User::factory()->create());
        $owner = Funder::owner();
        $inv = Funder::oldInvestor();
        $other = $this->variant('Other', $owner->id);
        $po = PurchaseImport::create(['original_filename' => 'p', 'status' => 'ordered', 'funder_id' => $inv->id]);

        app(PurchaseReceivingService::class)->receive($po, [[
            'id' => -1, 'product_name' => 'Fresh', 'variant_name' => null, 'sku' => 'F1', 'quantity' => 2, 'unit_cost' => 5, 'total_cost' => 10,
        ]]);

        $this->assertSame($inv->id, Product::where('name', 'Fresh')->first()->funder_id);
        $this->assertSame($owner->id, $other->product->fresh()->funder_id);
    }

    public function test_receive_lines_retags_to_the_purchase_funder(): void
    {
        $this->actingAs(User::factory()->create());
        $inv = Funder::oldInvestor();
        $v = $this->variant('P', Funder::owner()->id);
        $po = PurchaseImport::create(['original_filename' => 'p', 'status' => 'ordered', 'funder_id' => $inv->id]);
        $item = $po->items()->create(['product_name' => 'P', 'product_variant_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 3, 'unit_cost' => 5, 'total_cost' => 15]);

        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 3]]);

        $this->assertSame($inv->id, $v->product->fresh()->funder_id);
    }

    /** NULL purchase funder = "not specified" (AI/mobile import, quotation PO): existing tags stay, new products stay NULL. */
    public function test_receiving_a_null_funder_purchase_leaves_product_tags_untouched(): void
    {
        $this->actingAs(User::factory()->create());
        $inv = Funder::oldInvestor();
        $v = $this->variant('P', $inv->id);
        $po = PurchaseImport::create(['original_filename' => 'p', 'status' => 'ordered']);
        $item = $po->items()->create(['product_name' => 'P', 'product_variant_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 3, 'unit_cost' => 5, 'total_cost' => 15]);

        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 3]]);
        $this->assertSame($inv->id, $v->product->fresh()->funder_id);

        $po2 = PurchaseImport::create(['original_filename' => 'p2', 'status' => 'draft']);
        app(PurchaseReceivingService::class)->receive($po2, [
            ['id' => -1, 'product_name' => 'P', 'variant_name' => null, 'sku' => 'P-1', 'quantity' => 1, 'unit_cost' => 5, 'total_cost' => 5],
            ['id' => -2, 'product_name' => 'Brand new', 'variant_name' => null, 'sku' => 'BN-1', 'quantity' => 1, 'unit_cost' => 5, 'total_cost' => 5],
        ]);
        $this->assertSame($inv->id, $v->product->fresh()->funder_id);
        $this->assertNull(Product::where('name', 'Brand new')->first()->funder_id);
    }

    public function test_hook_falls_back_to_owner_when_the_product_lookup_throws(): void
    {
        $owner = Funder::owner();
        $v = $this->variant('A', Funder::oldInvestor()->id);
        $inv = Invoice::create(['name' => 'Cust']);
        \Illuminate\Support\Facades\DB::listen(function ($q) {
            if (str_contains($q->sql, 'product_variants')) {
                throw new \RuntimeException('lookup failed');
            }
        });

        $item = InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => $v->id, 'name' => 'x']);

        $this->assertSame($owner->id, $item->fresh()->funder_id);
    }
}
