<?php

namespace Tests\Feature\Preorder;

use App\Actions\AcceptQuotation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseQuotation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Preorder\DemandPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemandPoolTest extends TestCase
{
    use RefreshDatabase;

    private function demand(ProductVariant $v, int $qty, string $status = 'open', ?string $depositAt = null): PreorderDemand
    {
        $c = Customer::create(['name' => 'C'.uniqid(), 'phone' => '017'.random_int(10000000, 99999999)]);

        return PreorderDemand::create(['invoice_id' => Invoice::create(['name' => 'A', 'total' => '100'])->id, 'variant_id' => $v->id,
            'customer_id' => $c->id, 'qty' => $qty, 'status' => $status, 'deposit_at' => $depositAt]);
    }

    private function variant(string $status = 'active'): ProductVariant
    {
        return ProductVariant::create(['product_id' => Product::create(['name' => 'Tee', 'status' => $status])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => 100, 'stock' => 0]);
    }

    public function test_groups_by_variant_with_demanded_quoted_ordered_to_buy(): void
    {
        $v = $this->variant('preorder_only');
        $this->demand($v, 3);
        $this->demand($v, 2, 'quoted');
        $this->demand($v, 4, 'ordered');
        $this->demand($v, 9, 'cancelled');
        $this->demand($v, 7, 'allocated');

        $this->actingAs(User::factory()->create())->get(route('demand-pool.index'))->assertInertia(fn ($p) => $p->component('demand-pool/Index')
            ->has('groups', 1)
            ->where('groups.0.demanded', 9)->where('groups.0.quoted', 2)->where('groups.0.ordered', 4)->where('groups.0.to_buy', 3)
            ->where('groups.0.draft', true)->has('groups.0.rows', 3));
    }

    public function test_request_quotation_creates_draft_links_demand_and_marks_quoted(): void
    {
        $v = $this->variant();
        $a = $this->demand($v, 3);
        $b = $this->demand($v, 2);
        $supplier = Supplier::create(['name' => 'Acme']);

        $this->actingAs(User::factory()->create())->post(route('demand-pool.request-quotation'), ['supplier_id' => $supplier->id, 'demand_ids' => [$a->id, $b->id]])->assertRedirect();

        $q = PurchaseQuotation::with('items')->firstOrFail();
        $this->assertSame(['draft', $supplier->id], [$q->status, $q->supplier_id]);
        $this->assertEqualsCanonicalizing([[$a->id, 3], [$b->id, 2]], $q->items->map(fn ($i) => [$i->demand_id, $i->qty])->all());
        $a->refresh();
        $this->assertSame('quoted', $a->status);
        $this->assertSame($q->items->firstWhere('demand_id', $a->id)->id, $a->purchase_quotation_item_id);
    }

    public function test_only_open_demand_can_be_requested(): void
    {
        $d = $this->demand($this->variant(), 3, 'quoted');
        $s = Supplier::create(['name' => 'Acme']);
        $this->actingAs(User::factory()->create())->post(route('demand-pool.request-quotation'), ['supplier_id' => $s->id, 'demand_ids' => [$d->id]])->assertSessionHasErrors('demand_ids');
        $this->assertSame(0, PurchaseQuotation::count());
    }

    public function test_accepting_the_quotation_marks_demand_ordered_and_links_purchase_line(): void
    {
        $this->actingAs(User::factory()->create());
        $d = $this->demand($this->variant(), 3);
        $s = Supplier::create(['name' => 'Acme']);
        $q = app(DemandPool::class)->requestQuotation($s->id, [$d->id]);
        $q->update(['status' => 'quoted']);
        $q->items()->update(['quoted_price' => 50]);

        $po = app(AcceptQuotation::class)($q->fresh());

        $d->refresh();
        $this->assertSame(['ordered', $po->items()->first()->id], [$d->status, $d->purchase_item_id]);
    }
}
