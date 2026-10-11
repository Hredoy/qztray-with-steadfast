<?php

namespace Tests\Feature\Inventory;

use App\Models\StockTake;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockUnverifiedBannerTest extends TestCase
{
    use RefreshDatabase;

    private function prop(): mixed
    {
        return $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))->viewData('page')['props']['stockUnverified'] ?? null;
    }

    public function test_banner_flag_follows_applied_stock_take(): void
    {
        config(['features.stock_count' => true]);
        $this->assertTrue($this->prop());

        StockTake::create(['warehouse_id' => Warehouse::default()->id, 'status' => 'applied', 'applied_at' => now()]);
        $this->assertFalse($this->prop());
    }

    public function test_banner_hidden_when_flag_off(): void
    {
        $this->assertFalse($this->prop());
    }
}
