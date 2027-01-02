<?php

namespace Tests\Feature\Sales;

use App\Jobs\ProcessPrintJob;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\DirectPrintService;
use App\Services\InvoicePrintPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class FulfillmentSlipTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $extra = []): Invoice
    {
        return Invoice::create($extra + ['invoice_id' => 'INV-9', 'name' => 'Rahim', 'phone' => '017', 'address' => 'Dhaka', 'delivery_type' => 2, 'cod' => 0, 'total' => '230']);
    }

    private function withLines(): Invoice
    {
        $i = $this->invoice();
        $product = Product::create(['name' => 'Blue Tee']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'variant_name' => 'XL', 'sku' => 'TEE-XL', 'sale_price' => 99]);
        InvoiceItem::create(['invoice_id' => $i->id, 'product_variant_id' => $variant->id, 'name' => 'Blue Tee XL', 'qty' => 3, 'unit_price' => 99, 'line_total' => 297]);

        return $i->fresh();
    }

    public function test_slip_lists_product_variant_and_quantity_without_prices(): void
    {
        $data = app(InvoicePrintPdfService::class)->fulfillmentData($this->withLines());

        $this->assertSame([['name' => 'Blue Tee', 'variant' => 'XL', 'qty' => 3]], $data['lines']);
        $html = view('prints.pdf._fulfillment-body', $data)->render();
        foreach (['INV-9', 'Rahim', 'Blue Tee', 'XL', 'Total quantity: 3'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('99', $html);
        $this->assertStringNotContainsString('297', $html);
    }

    public function test_usb_printing_pauses_only_while_another_slip_waits(): void
    {
        Sleep::fake();
        $this->mock(DirectPrintService::class)->shouldReceive('printPdf');
        $i = $this->withLines();
        [$first, $second] = collect([1, 2])->map(fn () => $i->printJobs()->create(['type' => 'fulfillment', 'status' => 'queued']));

        ProcessPrintJob::dispatchSync($first->id);
        Sleep::assertSequence([Sleep::for(8)->seconds()]);

        Sleep::fake();
        ProcessPrintJob::dispatchSync($second->id);
        Sleep::assertNeverSlept();
    }

    public function test_legacy_invoice_falls_back_to_the_instruction(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '[{"item":"Old Shirt","qty":"3","details":"red","note":""}]']]]]]])]);
        $data = app(InvoicePrintPdfService::class)->fulfillmentData($this->invoice(['instruction' => '3 red shirts']));

        $this->assertSame([['name' => 'Old Shirt', 'variant' => 'red', 'qty' => '3']], $data['lines']);
        $this->assertSame(3, $data['totalQty']);
    }

    public function test_preview_bulk_and_usb_queue(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create());
        $i = $this->withLines();

        $r = $this->get("/invoices/{$i->id}/print/document/fulfillment")->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('content-type'));
        $this->get(route('invoices.fulfillment-slips.bulk', ['ids' => [$i->id]]))->assertOk()->assertSee('FULFILLMENT SLIP')->assertSee('Blue Tee');

        $this->post(route('invoices.print-jobs.store', $i), ['type' => 'fulfillment'])->assertSessionHasNoErrors();
        $this->post(route('invoices.print-jobs.bulk'), ['ids' => [$i->id], 'type' => 'fulfillment'])->assertSessionHasNoErrors();
        $this->assertSame(2, $i->printJobs()->where('type', 'fulfillment')->count());
        Queue::assertPushed(ProcessPrintJob::class, 2);
        $this->assertStringStartsWith('%PDF', app(InvoicePrintPdfService::class)->build($i, 'fulfillment')->output());
    }
}
