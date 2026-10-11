<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseQuotation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseQuotationPagesTest extends TestCase
{
    use RefreshDatabase;

    private function quotation(?string $phone = '01712345678'): PurchaseQuotation
    {
        $this->actingAs(User::factory()->create());
        $supplier = Supplier::create(['name' => 'Acme', 'phone' => $phone]);
        $v = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $this->post(route('purchase-quotations.store'), ['supplier_id' => $supplier->id, 'items' => [
            ['variant_id' => $v->id, 'qty' => 5], ['draft_product_name' => 'New Cap', 'qty' => 2],
        ]])->assertRedirect();

        return PurchaseQuotation::firstOrFail();
    }

    public function test_pages_render_with_expected_components(): void
    {
        $q = $this->quotation();
        $this->get(route('purchase-quotations.index'))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-quotations/Index'));
        $this->get(route('purchase-quotations.create'))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-quotations/Form'));
        $this->get(route('purchase-quotations.edit', $q))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-quotations/Form'));
        $this->get(route('purchase-quotations.show', $q))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-quotations/Show')->where('transitions', ['sent']));
    }

    public function test_whatsapp_link_is_built_not_sent(): void
    {
        $q = $this->quotation();
        $this->get(route('purchase-quotations.show', $q))->assertInertia(fn ($p) => $p
            ->where('whatsapp_url', fn ($u) => str_starts_with($u, 'https://wa.me/8801712345678?text=') && str_contains($u, urlencode($q->number))));
    }

    public function test_whatsapp_url_null_without_phone(): void
    {
        $q = $this->quotation(null);
        $this->get(route('purchase-quotations.show', $q))->assertInertia(fn ($p) => $p->where('whatsapp_url', null));
    }

    public function test_pdf_downloads(): void
    {
        $q = $this->quotation();
        $res = $this->get(route('purchase-quotations.pdf', $q))->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('content-type'));
    }
}
