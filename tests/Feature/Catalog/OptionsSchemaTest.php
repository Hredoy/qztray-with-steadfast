<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use App\Models\VariantCostHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OptionsSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_keep_existing_rows_simple(): void
    {
        $v = ProductVariant::factory()->create();
        $v->refresh();
        $this->assertSame('simple', $v->product->refresh()->type);
        $this->assertSame('active', $v->product->status);
        $this->assertNull($v->barcode);
        $this->assertFalse($v->is_default);
        $this->assertSame(0, $v->reorder_level);
    }

    public function test_relations_and_unique_barcode(): void
    {
        $p = Product::create(['name' => 'Tee', 'type' => 'variable']);
        $o = ProductOption::create(['product_id' => $p->id, 'name' => 'Size']);
        $o->values()->create(['value' => 'M']);
        $v = ProductVariant::factory()->create(['product_id' => $p->id, 'barcode' => 'B1', 'option_values' => ['Size' => 'M']]);
        $v->costHistory()->create(['new_cost' => 5, 'source' => 'manual']);

        $this->assertSame('M', $p->options->first()->values->first()->value);
        $this->assertSame(['Size' => 'M'], $v->fresh()->option_values);
        $this->assertSame(1, VariantCostHistory::count());

        $this->expectException(\Illuminate\Database\QueryException::class);
        ProductVariant::factory()->create(['barcode' => 'B1']);
    }

    public function test_rollback_removes_day18_schema(): void
    {
        // Later migrations stack on top, so roll back until the Day 18 tables are gone instead of a fixed step count.
        for ($i = 0; $i < 500 && Schema::hasTable('product_options'); $i++) {
            Artisan::call('migrate:rollback', ['--step' => 1]);
        }
        $this->assertFalse(Schema::hasTable('product_options'));
        $this->assertFalse(Schema::hasTable('variant_cost_history'));
        $this->assertFalse(Schema::hasColumn('product_variants', 'barcode'));
        $this->assertFalse(Schema::hasColumn('products', 'type'));
        $this->assertTrue(Schema::hasTable('product_variants'));
    }
}
