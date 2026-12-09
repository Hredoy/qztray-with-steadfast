<?php

namespace Tests\Feature\Funding;

use App\Models\Funder;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Support\FundingBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FundingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_creates_owner_investor_and_tags_existing_rows(): void
    {
        $product = Product::create(['name' => 'Widget']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'variant_name' => 'Std', 'sku' => 'W-1', 'cost_price' => 0, 'sale_price' => 10, 'stock' => 0]);
        $invoice = Invoice::create(['name' => 'Cust']);
        $tagged = InvoiceItem::create(['invoice_id' => $invoice->id, 'product_variant_id' => $variant->id, 'name' => 'Widget']);
        $loose = InvoiceItem::create(['invoice_id' => $invoice->id, 'name' => 'Custom line']);
        $purchase = PurchaseImport::create(['original_filename' => 'p.pdf', 'status' => 'received']);

        // Legacy rows predate the creating hook's funder snapshot.
        InvoiceItem::query()->update(['funder_id' => null]);

        FundingBackfill::run();

        $owner = Funder::owner();
        $this->assertTrue($owner->is_owner);
        $this->assertEquals(100, $owner->profit_share_pct);
        $this->assertFalse($owner->return_capital);

        $investor = Funder::oldInvestor();
        $this->assertSame('Investor 1', $investor->name);
        $this->assertFalse($investor->is_owner);
        // owes nothing until the owner sets real terms
        $this->assertFalse($investor->return_capital);
        $this->assertEquals(0, $investor->profit_share_pct);
        $this->assertTrue($investor->is_active);

        $this->assertSame($investor->id, $product->fresh()->funder_id);
        $this->assertSame($investor->id, $tagged->fresh()->funder_id);
        $this->assertSame($owner->id, $loose->fresh()->funder_id);
        // existing purchases stay "not specified": receiving them later must not retag products
        $this->assertNull($purchase->fresh()->funder_id);

        FundingBackfill::run();

        $this->assertSame(1, Funder::where('is_owner', true)->count());
        $this->assertSame(1, Funder::where('name', 'Investor 1')->count());
        $this->assertSame(2, Funder::count());
    }

    public function test_backfill_seeds_rows_without_the_model_and_respects_existing_rows(): void
    {
        // the migration already seeded; a re-run on a DB where the owner renamed and set terms changes nothing
        $investor = Funder::where('name', 'Investor 1')->firstOrFail();
        $investor->update(['return_capital' => true, 'profit_share_pct' => 30]);
        Funder::where('is_owner', true)->update(['name' => 'Me']);

        FundingBackfill::run();

        $this->assertSame(2, Funder::count());
        $this->assertTrue($investor->fresh()->return_capital);
        $this->assertEquals(30, $investor->fresh()->profit_share_pct);
        $this->assertSame('Me', Funder::owner()->name);
        $this->assertEquals(100, Funder::owner()->profit_share_pct);
    }
}
