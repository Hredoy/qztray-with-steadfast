<?php

namespace Tests\Feature\Sales;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Services\InvoicePrintPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $extra = []): Invoice
    {
        return Invoice::create($extra + ['invoice_id' => 'INV-1', 'name' => 'Rahim', 'phone' => '017', 'address' => 'Dhaka', 'delivery_type' => 2, 'cod' => 0, 'total' => '230']);
    }

    private function withLines(): Invoice
    {
        $i = $this->invoice(['grand_total' => 230, 'paid_amount' => 100, 'due_amount' => 130, 'instruction' => 'ignored text']);
        InvoiceItem::create(['invoice_id' => $i->id, 'name' => 'Blue Tee', 'sku' => 'TEE-B', 'qty' => 2, 'unit_price' => 100, 'discount' => 10, 'tax_amount' => 20, 'line_total' => 210]);
        InvoicePayment::create(['invoice_id' => $i->id, 'amount' => 100, 'method' => 'bkash', 'type' => 'payment']);

        return $i->fresh();
    }

    public function test_new_invoice_lines_come_from_invoice_items_not_instruction(): void
    {
        Http::fake();
        $data = app(InvoicePrintPdfService::class)->documentData($this->withLines());

        $this->assertFalse($data['legacy']);
        $this->assertSame('Blue Tee', $data['lines'][0]['name']);
        $this->assertSame(2, $data['lines'][0]['qty']);
        $this->assertCount(1, $data['payments']);
        Http::assertNothingSent();
        $html = view('prints.pdf.invoice-a4', $data)->render();
        $this->assertStringContainsString('TEE-B', $html);
        $this->assertStringContainsString('210.00', $html);
    }

    public function test_legacy_invoice_falls_back_to_parsed_instruction(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '[{"item":"Old Shirt","qty":"3","details":"red","note":""}]']]]]]])]);
        $data = app(InvoicePrintPdfService::class)->documentData($this->invoice(['instruction' => '3 red shirts']));

        $this->assertTrue($data['legacy']);
        $this->assertSame('Old Shirt', $data['lines'][0]['name']);
        $this->assertStringContainsString('Old Shirt', view('prints.pdf.invoice-thermal', $data)->render());
    }

    public function test_all_print_endpoints_generate_pdfs(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $this->actingAs(User::factory()->create());
        $i = $this->withLines();

        foreach (['print/document/a4', 'print/document/thermal', 'print/combined-receipt', 'print/instruction-pdf', 'print/packaging-slip', 'print/logo-pdf'] as $p) {
            $r = $this->get("/invoices/{$i->id}/$p")->assertOk();
            $this->assertStringContainsString('application/pdf', $r->headers->get('content-type'), $p);
        }
        $this->get("/invoices/{$i->id}/print/document/xyz")->assertNotFound();
    }

    public function test_signed_public_pdf_and_share_bundle(): void
    {
        $i = $this->withLines();
        $share = app(\App\Services\InvoiceShareService::class);

        $this->get("/i/{$i->id}/pdf")->assertForbidden();
        $r = $this->get($share->pdfUrl($i))->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('content-type'));
        $this->get($share->pdfUrl($i, true))->assertOk()->assertHeader('content-disposition');

        $bundle = $share->bundle($i);
        $this->assertStringContainsString('Blue Tee', $bundle['text']);
        $this->assertStringNotContainsString('http', $bundle['text']);
        $this->assertStringStartsWith('https://wa.me/', $bundle['whatsapp_url']);

        $this->actingAs(User::factory()->create());
        $this->getJson("/invoices/{$i->id}/share")->assertOk()->assertJsonStructure(['text', 'pdf_url', 'whatsapp_url']);
        $this->get("/invoices/{$i->id}/print/document/a4?download=1")->assertOk()->assertHeader('content-disposition');
    }
}
