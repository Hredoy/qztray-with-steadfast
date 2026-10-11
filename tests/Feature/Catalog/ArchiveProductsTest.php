<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use App\Services\PurchaseReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchiveProductsTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, string $sku, string $barcode, int $stock = 0): ProductVariant
    {
        $p = Product::create(['name' => $name, 'sku' => $sku, 'status' => 'active']);
        $v = $p->variants()->create(['sku' => $sku.'-V', 'barcode' => $barcode, 'sale_price' => 100, 'stock' => 0, 'is_active' => true]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    public function test_report_changes_nothing(): void
    {
        $this->product('Tee', 'TEE', '111');

        $this->artisan('erp:archive-products')->expectsOutputToContain('Would archive 1 product(s) and 1 variant(s)')->assertExitCode(0);
        $this->assertSame('active', Product::first()->status);
    }

    public function test_apply_archives_frees_codes_and_keeps_stock_then_restore_puts_it_all_back(): void
    {
        $v = $this->product('Tee', 'TEE', '111', 5);
        $this->product('Cap', 'CAP', '222');
        $Product = Product::where('name', 'Tee')->first();

        $this->artisan('erp:archive-products', ['--apply' => true])->assertExitCode(0);

        $this->assertSame('inactive', $Product->fresh()->status);
        $this->assertSame(['TEE~A'.$Product->id, 'TEE-V~A'.$v->id, null, false], [$Product->fresh()->sku, $v->fresh()->sku, $v->fresh()->barcode, (bool) $v->fresh()->is_active]);
        $this->assertSame(5, \App\Models\StockLevel::where('product_variant_id', $v->id)->first()->on_hand);        // stock stays on the books
        $this->assertSame([], ProductVariant::sellable()->pluck('id')->all());                                      // archived goods are hidden from pickers; stock stays on the books (counted via countable)
        $this->assertSame([$v->id], ProductVariant::countable()->pluck('id')->all());

        // the same goods can now be entered again under the same codes
        $fresh = $this->product('Tee', 'TEE', '111');
        $this->assertNotSame($v->id, $fresh->id);

        $file = glob(storage_path('app/archives/products-*.json'))[0];
        $this->artisan('erp:archive-products', ['--restore' => $file])->expectsOutputToContain('stayed archived')->assertExitCode(0);
        $this->assertSame('inactive', $Product->fresh()->status);                                                    // its code was taken by the new Tee, so it stays archived
        $this->assertSame('active', Product::where('name', 'Cap')->first()->status);                                // untouched code: restored
        $this->assertSame('CAP', Product::where('name', 'Cap')->first()->sku);
        array_map('unlink', glob(storage_path('app/archives/*.json')));
    }

    public function test_receiving_never_attaches_to_an_archived_product(): void
    {
        $old = $this->product('Tee', 'TEE', '111');
        $this->artisan('erp:archive-products', ['--apply' => true])->assertExitCode(0);
        array_map('unlink', glob(storage_path('app/archives/*.json')));
        $po = \App\Models\PurchaseImport::create(['original_filename' => 'x', 'supplier' => 'S', 'status' => 'ordered', 'source' => 'manual', 'total_amount' => 40, 'amount_paid' => 0, 'due' => 40]);
        $item = $po->items()->create(['product_name' => 'Tee', 'quantity' => 4, 'unit_cost' => 10, 'total_cost' => 40]);

        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 4]]);

        $newVariantId = $item->fresh()->product_variant_id;
        $this->assertNotSame($old->id, $newVariantId);                                  // a new product was created
        $this->assertSame(2, Product::where('name', 'Tee')->count());
        $this->assertSame(4, \App\Models\StockLevel::where('product_variant_id', $newVariantId)->first()->on_hand);
    }
}
