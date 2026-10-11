<?php

namespace Tests\Feature\Inventory;

use App\Models\Store;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_exist(): void
    {
        foreach (['warehouses', 'stores', 'stock_levels', 'stock_movements'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
    }

    public function test_default_warehouse_and_store_are_seeded(): void
    {
        $this->assertSame(1, Warehouse::where('is_default', true)->count());
        $this->assertSame(1, Store::where('is_default', true)->count());
        $this->assertTrue(Warehouse::default()->is_default);
    }
}
