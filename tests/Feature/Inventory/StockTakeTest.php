<?php

namespace Tests\Feature\Inventory;

use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\StockCountExcel;
use App\Services\Inventory\StockTakeService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class StockTakeTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $qty): ProductVariant
    {
        $v = ProductVariant::factory()->create();
        $qty && app(InventoryService::class)->move($v, 'purchase', $qty, ['purchase', 1]);

        return $v;
    }

    public function test_diff_signs_and_first_take_is_opening_then_adjustment(): void
    {
        [$a, $b, $c] = [$this->variant(10), $this->variant(5), $this->variant(3)];
        $svc = app(StockTakeService::class);

        $svc->apply($svc->draft([$a->id => 7, $b->id => 9, $c->id => 3]));

        $this->assertSame(7, StockLevel::forVariant($a)->on_hand);
        $this->assertSame(9, StockLevel::forVariant($b)->on_hand);
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $a->id, 'type' => 'opening', 'qty' => -3]);
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $b->id, 'type' => 'opening', 'qty' => 4]);
        $this->assertSame(0, StockMovement::where(['product_variant_id' => $c->id, 'type' => 'opening'])->count());

        $svc->apply($svc->draft([$a->id => 8]));
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $a->id, 'type' => 'adjustment', 'qty' => 1]);
    }

    public function test_cannot_apply_twice_and_uncounted_untouched(): void
    {
        [$a, $b] = [$this->variant(10), $this->variant(4)];
        $svc = app(StockTakeService::class);
        $take = $svc->draft([$a->id => 6, $b->id => null]);
        $svc->apply($take);

        try {
            $svc->apply($take);
            $this->fail('second apply must throw');
        } catch (\DomainException) {
        }
        $this->assertSame(6, StockLevel::forVariant($a)->on_hand);
        $this->assertSame(4, StockLevel::forVariant($b)->on_hand);
        $this->assertSame('applied', $take->fresh()->status);
        $this->assertSame(-4, $take->items()->where('product_variant_id', $a->id)->first()->diff);
    }

    public function test_failure_rolls_back_whole_take_and_invariants_hold(): void
    {
        [$a, $b] = [$this->variant(10), $this->variant(5)];
        app(InventoryService::class)->reserve($b, 4);
        $svc = app(StockTakeService::class);
        $take = $svc->draft([$a->id => 1, $b->id => 2]); // 2 < reserved 4

        try {
            $svc->apply($take);
            $this->fail('expected InsufficientStock');
        } catch (\App\Exceptions\InsufficientStock) {
        }
        $this->assertSame(10, StockLevel::forVariant($a)->on_hand);
        $this->assertSame('draft', $take->fresh()->status);

        $svc->apply($svc->draft([$a->id => 3]));
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    private function xlsx(array $rows, array $header = ['variant_id', 'counted']): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sc').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues($header));
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'sc.xlsx', null, null, true);
    }

    public function test_page_template_and_excel_round_trip(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->variant(10);
        $this->get(route('inventory.stock-count.show'))->assertOk();
        $this->get(route('inventory.stock-count.template'))->assertOk();
        $this->get(route('inventory.stock-count.template', ['hide_system' => 1]))->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'sc').'.xlsx';
        app(StockCountExcel::class)->template($path, true);
        $this->assertSame(['counts' => [], 'errors' => []], app(StockCountExcel::class)->parse($path));

        $this->post(route('inventory.stock-count.preview'), ['file' => $this->xlsx([[$a->id, 12]])])
            ->assertSessionHas('preview', fn ($p) => $p['errors'] === [] && $p['counts'] === [$a->id => 12]);
        $this->post(route('inventory.stock-count.apply'), ['counts' => [$a->id => 12]])->assertRedirect();
        $this->assertSame(12, StockLevel::forVariant($a)->on_hand);
    }

    public function test_bad_rows_reported_and_nothing_written(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->variant(10);
        $this->post(route('inventory.stock-count.preview'), ['file' => $this->xlsx([[$a->id, 3], [999, 1], [$a->id, 2], [$a->id + 0, 'x.5']])])
            ->assertSessionHas('preview', fn ($p) => count($p['errors']) === 3);
        $this->post(route('inventory.stock-count.preview'), ['file' => $this->xlsx([[1, 1]], ['foo', 'bar'])])
            ->assertSessionHas('preview', fn ($p) => count($p['errors']) === 1);
        $this->assertSame(10, StockLevel::forVariant($a)->on_hand);
        $this->assertSame(0, \App\Models\StockTake::count());
    }

    public function test_apply_rejects_bad_payload(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->variant(2);
        $this->post(route('inventory.stock-count.apply'), ['counts' => [$a->id => -1]])->assertSessionHasErrors('counts.'.$a->id);
        $this->post(route('inventory.stock-count.apply'), ['counts' => [9999 => 1]])->assertStatus(422);
    }

    public function test_count_lists_disabled_variants_only_when_stocked(): void
    {
        $stocked = $this->variant(4);
        $stocked->update(['is_active' => false]);
        $empty = ProductVariant::factory()->create(['is_active' => false]);
        $active = ProductVariant::factory()->create();

        $page = $this->actingAs(User::factory()->create())->get(route('inventory.stock-count.show'));
        $ids = collect($page->viewData('page')['props']['variants'])->pluck('id')->all();
        $this->assertContains($stocked->id, $ids);
        $this->assertContains($active->id, $ids);
        $this->assertNotContains($empty->id, $ids);

        $path = tempnam(sys_get_temp_dir(), 'sc').'.xlsx';
        app(StockCountExcel::class)->template($path, false);
        $r = new \OpenSpout\Reader\XLSX\Reader;
        $r->open($path);
        $cells = [];
        foreach ($r->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells[] = $row->toArray()[0] ?? null;
            }
        }
        $r->close();
        $this->assertContains($stocked->id, array_map('intval', $cells));
        $this->assertNotContains($empty->id, array_map('intval', $cells));
    }
}
