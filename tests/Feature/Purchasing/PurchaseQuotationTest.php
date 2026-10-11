<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseQuotation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchaseQuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchaseQuotationTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->supplier = Supplier::create(['name' => 'Acme', 'phone' => '01712345678']);
        $this->variant = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
    }

    private function payload(array $over = []): array
    {
        return $over + ['supplier_id' => $this->supplier->id, 'valid_until' => '2026-12-01', 'items' => [
            ['variant_id' => $this->variant->id, 'qty' => 5, 'moq' => 10, 'lead_time_days' => 7],
            ['draft_product_name' => 'New Cap', 'draft_options' => ['Color' => 'Red'], 'qty' => 3, 'is_free_stock' => true],
        ]];
    }

    private function make(string $status = 'draft'): PurchaseQuotation
    {
        $this->post(route('purchase-quotations.store'), $this->payload())->assertRedirect();

        return tap(PurchaseQuotation::firstOrFail())->update(['status' => $status]);
    }

    public function test_legal_transitions_only(): void
    {
        $legal = ['draft' => ['sent'], 'sent' => ['quoted', 'rejected', 'expired'], 'quoted' => ['accepted', 'rejected', 'expired']];
        foreach (array_keys(PurchaseQuotationService::TRANSITIONS) as $from) {
            foreach (array_keys(PurchaseQuotationService::TRANSITIONS) as $to) {
                $this->assertSame(in_array($to, $legal[$from] ?? [], true), PurchaseQuotationService::canTransition($from, $to), "$from->$to");
            }
        }
    }

    public function test_illegal_transition_throws(): void
    {
        $this->expectException(ValidationException::class);
        (new PurchaseQuotationService)->transition($this->make('draft'), 'quoted');
    }

    public function test_store_creates_numbered_draft_with_items(): void
    {
        $q = $this->make();
        $this->assertMatchesRegularExpression('/^PQ-\d{6}0001$/', $q->number);
        $this->assertSame('draft', $q->status);
        $this->assertCount(2, $q->items);
        $this->assertNull($q->items[1]->variant_id);
        $this->assertSame(['Color' => 'Red'], $q->items[1]->draft_options);
    }

    public function test_line_needs_variant_or_draft_name(): void
    {
        $this->post(route('purchase-quotations.store'), $this->payload(['items' => [['qty' => 1]]]))->assertSessionHasErrors('items.0.variant_id');
    }

    public function test_status_actions_via_http(): void
    {
        $q = $this->make();
        $this->post(route('purchase-quotations.status', $q), ['status' => 'quoted'])->assertSessionHasErrors('status');
        $this->post(route('purchase-quotations.status', $q), ['status' => 'sent'])->assertSessionHasNoErrors();
        $this->assertSame('sent', $q->fresh()->status);
        $this->post(route('purchase-quotations.status', $q), ['status' => 'accepted'])->assertSessionHasErrors('status');
    }

    public function test_accepted_is_locked(): void
    {
        $q = $this->make('accepted');
        $this->get(route('purchase-quotations.edit', $q))->assertForbidden();
        $this->put(route('purchase-quotations.update', $q), $this->payload())->assertForbidden();
    }

    public function test_update_replaces_items_while_open(): void
    {
        $q = $this->make('quoted');
        $this->put(route('purchase-quotations.update', $q), $this->payload(['items' => [['variant_id' => $this->variant->id, 'qty' => 9, 'quoted_price' => 12.5]]]))->assertRedirect();
        $this->assertSame([9], $q->items()->pluck('qty')->all());
    }
}
