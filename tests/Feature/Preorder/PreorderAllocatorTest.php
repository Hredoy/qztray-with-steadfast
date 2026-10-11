<?php

namespace Tests\Feature\Preorder;

use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Preorder\PreorderAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreorderAllocatorTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        $this->v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T1', 'sale_price' => 100, 'stock' => 0]);
    }

    private function demand(int $qty, ?string $depositAt, string $status = 'ordered'): PreorderDemand
    {
        return PreorderDemand::create(['invoice_id' => Invoice::create(['name' => 'A', 'total' => '100'])->id, 'variant_id' => $this->v->id,
            'qty' => $qty, 'status' => $status, 'deposit_at' => $depositAt]);
    }

    /** Goods arrive: on_hand grows first (PurchaseReceivingService), then the allocator runs. */
    private function receive(int $qty, array $opts = []): array
    {
        app(InventoryService::class)->move($this->v, 'purchase', $qty);

        return app(PreorderAllocator::class)->allocate($this->v, $qty, $opts);
    }

    private function level(): array
    {
        $l = StockLevel::where('product_variant_id', $this->v->id)->firstOrFail();

        return [$l->on_hand, $l->reserved];
    }

    public function test_exact_receipt_allocates_everyone(): void
    {
        $a = $this->demand(3, '2026-10-01 10:00:00');
        $b = $this->demand(2, '2026-10-02 10:00:00');

        $r = $this->receive(5);

        $this->assertSame([5, 0], [$r['allocated'], $r['free']]);
        $this->assertSame(['allocated', 3], [$a->fresh()->status, $a->fresh()->qty_allocated]);
        $this->assertSame(['allocated', 2], [$b->fresh()->status, $b->fresh()->qty_allocated]);
        $this->assertSame([5, 5], $this->level());
    }

    public function test_short_receipt_serves_first_paid_first_and_leaves_shortfall_partial(): void
    {
        $late = $this->demand(2, '2026-10-05 10:00:00');
        $early = $this->demand(3, '2026-10-01 10:00:00');
        $none = $this->demand(1, null); // no deposit: last in the queue

        $r = $this->receive(4);

        $this->assertSame([4, 0], [$r['allocated'], $r['free']]);
        $this->assertSame(['allocated', 3], [$early->fresh()->status, $early->fresh()->qty_allocated]);
        $this->assertSame(['partial', 1], [$late->fresh()->status, $late->fresh()->qty_allocated]);
        $this->assertSame(['ordered', 0], [$none->fresh()->status, $none->fresh()->qty_allocated]);
        $this->assertSame([4, 4], $this->level());
    }

    public function test_over_receipt_leaves_free_stock(): void
    {
        $a = $this->demand(3, '2026-10-01 10:00:00');

        $r = $this->receive(8);

        $this->assertSame([3, 5], [$r['allocated'], $r['free']]);
        $this->assertSame('allocated', $a->fresh()->status);
        $this->assertSame([8, 3], $this->level());
    }

    public function test_staff_priority_and_skip_override_the_queue_and_are_recorded(): void
    {
        $staff = User::factory()->create();
        $first = $this->demand(2, '2026-10-01 10:00:00');
        $second = $this->demand(2, '2026-10-02 10:00:00');
        $third = $this->demand(2, '2026-10-03 10:00:00');

        $r = $this->receive(4, ['priority' => [$third->id], 'skip' => [$first->id], 'user_id' => $staff->id]);

        $this->assertSame(4, $r['allocated']);
        $this->assertSame(['allocated', 'allocated', 'ordered'], [$third->fresh()->status, $second->fresh()->status, $first->fresh()->status]);
        $this->assertSame($staff->id, $third->allocations()->first()->overridden_by);
        $this->assertNull($second->allocations()->first()->overridden_by);
        $this->assertSame(0, $first->allocations()->count());
    }

    public function test_cancelling_midway_releases_the_reservation_and_passes_it_down_the_queue(): void
    {
        $a = $this->demand(3, '2026-10-01 10:00:00');
        $b = $this->demand(3, '2026-10-02 10:00:00');
        $this->receive(4); // a: 3, b: 1
        $this->assertSame([4, 4], $this->level());

        $freed = app(PreorderAllocator::class)->cancel($a);

        $this->assertSame(3, $freed);
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertSame(['allocated', 3], [$b->fresh()->status, $b->fresh()->qty_allocated]);
        $this->assertSame([4, 3], $this->level()); // 1 free stock left, b holds 3
    }

    public function test_never_reserves_more_than_is_available(): void
    {
        $a = $this->demand(5, '2026-10-01 10:00:00');
        app(InventoryService::class)->move($this->v, 'purchase', 5);
        app(InventoryService::class)->reserve($this->v, 4, ['invoice', 999]); // sold to someone else meanwhile

        $r = app(PreorderAllocator::class)->allocate($this->v, 5);

        $this->assertSame([1, 4], [$r['allocated'], $r['free']]);
        $this->assertSame(['partial', 1], [$a->fresh()->status, $a->fresh()->qty_allocated]);
        $this->assertSame([5, 5], $this->level());
    }

    public function test_cancelled_and_already_allocated_demand_is_ignored(): void
    {
        $this->demand(2, '2026-10-01 10:00:00', 'cancelled');
        $this->demand(2, '2026-10-01 10:00:00', 'allocated');

        $r = $this->receive(3);

        $this->assertSame([0, 3], [$r['allocated'], $r['free']]);
    }
}
