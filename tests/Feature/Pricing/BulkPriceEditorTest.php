<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceChange;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\VariantPrice;
use App\Services\Pricing\BulkPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class BulkPriceEditorTest extends TestCase
{
    use RefreshDatabase;

    private $v1;

    private $v2;

    private PriceList $retail;

    private PriceList $wholesale;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'super_admin')->first());
        $this->actingAs($admin);
        $p = Product::create(['name' => 'P']);
        $this->v1 = $p->variants()->create(['sku' => 'A', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $this->v2 = $p->variants()->create(['sku' => 'B', 'sale_price' => 0, 'stock' => 0, 'cost_price' => 0]);
        $this->retail = PriceList::where('code', 'retail')->first();
        $this->wholesale = PriceList::where('code', 'wholesale')->first();
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pt').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'p.xlsx', null, null, true);
    }

    public function test_index_lists_and_zero_filter_finds_missing_and_zero(): void
    {
        $this->get(route('prices.index'))->assertInertia(fn ($a) => $a->component('prices/Index')->has('rows', 2)->where('zeroCount', 2));
        $this->get(route('prices.index', ['zero' => 1]))->assertInertia(fn ($a) => $a->has('rows', 2));
        app(\App\Services\Pricing\VariantPriceService::class)->setPrice($this->v2, 5);
        app(\App\Services\Pricing\VariantPriceService::class)->setPrice($this->v1, 5, $this->wholesale);
        app(\App\Services\Pricing\VariantPriceService::class)->setPrice($this->v2, 5, $this->wholesale);
        $this->get(route('prices.index', ['zero' => 1]))->assertInertia(fn ($a) => $a->has('rows', 0)->where('zeroCount', 0));
    }

    public function test_inline_edit_audits_and_mirrors_sale_price(): void
    {
        $this->post(route('prices.update'), ['variant_id' => $this->v2->id, 'list_id' => $this->retail->id, 'price' => 250])->assertRedirect();
        $this->assertEquals(250, $this->v2->fresh()->sale_price);
        $c = PriceChange::sole();
        $this->assertEquals([0, 250, 'manual'], [(float) $c->old_price, (float) $c->new_price, $c->source]);
        $this->assertNotNull($c->user_id);
        $this->post(route('prices.update'), ['variant_id' => $this->v2->id, 'list_id' => $this->retail->id, 'price' => 250]);
        $this->assertSame(1, PriceChange::count()); // unchanged price is not audited
    }

    public function test_copy_applies_percent_and_rounding(): void
    {
        $this->v1->update(['sale_price' => 99]);
        $this->post(route('prices.copy'), ['from' => $this->retail->id, 'to' => $this->wholesale->id, 'percent' => -10, 'rounding' => 'none']);
        $this->assertEquals(89.1, VariantPrice::where(['product_variant_id' => $this->v1->id, 'price_list_id' => $this->wholesale->id])->value('price'));
        $this->post(route('prices.copy'), ['from' => $this->retail->id, 'to' => $this->wholesale->id, 'percent' => -10, 'rounding' => 'five']);
        $this->assertEquals(90, VariantPrice::where(['product_variant_id' => $this->v1->id, 'price_list_id' => $this->wholesale->id])->value('price'));
        $this->assertSame(0, VariantPrice::where(['product_variant_id' => $this->v2->id, 'price_list_id' => $this->wholesale->id])->count()); // zero source skipped
        $this->assertSame('copy', PriceChange::latest('id')->first()->source);
        $this->assertEquals(120.0, BulkPriceService::round(118, 'ten'));
    }

    public function test_copy_into_retail_mirrors_sale_price(): void
    {
        $this->v1->update(['sale_price' => 100]);
        app(\App\Services\Pricing\VariantPriceService::class)->setPrice($this->v1, 80, $this->wholesale);
        $this->post(route('prices.copy'), ['from' => $this->wholesale->id, 'to' => $this->retail->id, 'percent' => 50, 'rounding' => 'whole']);
        $this->assertEquals(120, $this->v1->fresh()->sale_price);
    }

    public function test_import_preview_then_apply(): void
    {
        $f = $this->xlsx([['variant id', 'sku', 'name', 'retail', 'wholesale'], [$this->v1->id, 'A', 'x', 120, ''], [$this->v2->id, 'B', 'y', '', 55]]);
        $res = $this->post(route('prices.import.preview'), ['file' => $f]);
        $p = session('preview');
        $this->assertSame([], $p['errors']);
        $this->assertCount(2, $p['changes']);
        $this->assertSame(0, PriceChange::count());
        $this->post(route('prices.import.apply'), ['changes' => $p['changes']])->assertRedirect(route('prices.index'));
        $this->assertEquals(120, $this->v1->fresh()->sale_price);
        $this->assertSame(['import', 'import'], PriceChange::pluck('source')->all());
    }

    public function test_import_with_bad_row_rejects_whole_file(): void
    {
        $f = $this->xlsx([['variant id', 'retail'], [$this->v1->id, 120], [$this->v2->id, 'abc'], [9999, 5]]);
        $this->post(route('prices.import.preview'), ['file' => $f]);
        $p = session('preview');
        $this->assertCount(2, $p['errors']);
        $this->assertSame([], $p['changes']);
        $this->assertEquals(100, $this->v1->fresh()->sale_price);
        $this->assertSame(0, PriceChange::count());
    }

    public function test_apply_with_invalid_change_writes_nothing(): void
    {
        $this->post(route('prices.import.apply'), ['changes' => [
            ['variant_id' => $this->v1->id, 'list_id' => $this->retail->id, 'price' => 1], ['variant_id' => 999, 'list_id' => 1, 'price' => 1],
        ]])->assertSessionHasErrors();
        $this->assertSame(0, PriceChange::count());
        $this->assertEquals(100, $this->v1->fresh()->sale_price);
    }

    public function test_export_has_one_column_per_list(): void
    {
        $this->get(route('prices.export'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'ex').'.xlsx';
        app(BulkPriceService::class)->export($path);
        $r = new \OpenSpout\Reader\XLSX\Reader;
        $r->open($path);
        foreach ($r->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $this->assertSame(['variant id', 'sku', 'name', 'retail', 'wholesale'], $row->toArray());
                break 2;
            }
        }
    }
}
