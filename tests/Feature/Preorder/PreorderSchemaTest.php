<?php

namespace Tests\Feature\Preorder;

use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\User;
use App\Support\Erp\PreorderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PreorderSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_and_columns_exist(): void
    {
        foreach (['preorder_demands', 'preorder_allocations'] as $t) {
            $this->assertTrue(Schema::hasTable($t));
        }
        $this->assertTrue(Schema::hasColumns('preorder_demands', ['invoice_item_id', 'variant_id', 'customer_id', 'qty', 'qty_allocated', 'deposit_at', 'status', 'purchase_quotation_item_id', 'purchase_item_id']));
        $this->assertTrue(Schema::hasColumns('preorder_allocations', ['demand_id', 'purchase_receipt_item_id', 'qty', 'overridden_by']));
    }

    public function test_product_accepts_preorder_only_status(): void
    {
        $p = Product::create(['name' => 'Drop', 'status' => Product::STATUS_PREORDER_ONLY]);
        $this->assertSame('preorder_only', $p->fresh()->status);
    }

    public function test_demand_remaining(): void
    {
        $d = new PreorderDemand(['qty' => 5, 'qty_allocated' => 2]);
        $this->assertSame(3, $d->remaining());
    }

    public function test_flag_defaults_off(): void
    {
        $this->assertFalse(PreorderSettings::enabled());
    }

    public function test_policy_settings_page_and_validation(): void
    {
        $u = $this->superAdmin();
        $this->assertSame(['refund_rule' => 'refund', 'deposit_min_percent' => 0.0, 'non_refundable_after_quotation' => false, 'allow_cod' => false], PreorderSettings::get());
        $this->actingAs($u)->get('/settings/preorder')->assertInertia(fn (Assert $p) => $p->component('settings/Preorder'));
        $this->actingAs($u)->put('/settings/preorder', ['refund_rule' => 'credit', 'deposit_min_percent' => 30, 'non_refundable_after_quotation' => true])->assertRedirect();
        $this->assertSame(['refund_rule' => 'credit', 'deposit_min_percent' => 30.0, 'non_refundable_after_quotation' => true, 'allow_cod' => false], PreorderSettings::get());
        $this->actingAs($u)->put('/settings/preorder', ['refund_rule' => 'bogus', 'deposit_min_percent' => 30, 'non_refundable_after_quotation' => true])->assertSessionHasErrors('refund_rule');
        $this->actingAs($u)->put('/settings/preorder', ['refund_rule' => 'refund', 'deposit_min_percent' => 101, 'non_refundable_after_quotation' => false])->assertSessionHasErrors('deposit_min_percent');
    }
}
