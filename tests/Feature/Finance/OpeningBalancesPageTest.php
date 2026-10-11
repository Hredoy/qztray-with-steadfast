<?php

namespace Tests\Feature\Finance;

use App\Models\CashAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class OpeningBalancesPageTest extends TestCase
{
    use RefreshDatabase;

    private function xlsx(array $accountRows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ob').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('Accounts');
        $w->addRow(Row::fromValues(['name', 'type', 'opening_balance']));
        foreach ($accountRows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->addNewSheetAndMakeItCurrent()->setName('Capital');
        $w->addRow(Row::fromValues(['account', 'type', 'amount', 'date', 'investor', 'notes']));
        $w->addRow(Row::fromValues(['Bank', 'deposit', 30000, '2026-10-01', 'Rahim', '']));
        $w->addNewSheetAndMakeItCurrent()->setName('SupplierPayments');
        $w->addRow(Row::fromValues(['supplier', 'account', 'amount', 'paid_at', 'method', 'notes']));
        $w->close();

        return new UploadedFile($path, 'ob.xlsx', null, null, true);
    }

    public function test_page_and_template_render(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('finance.opening-balances.show'))->assertOk();
        $this->get(route('finance.opening-balances.template'))->assertOk();
    }

    public function test_excel_with_bad_row_shows_error_and_writes_nothing(): void
    {
        $this->actingAs(User::factory()->create());
        $res = $this->post(route('finance.opening-balances.preview'), ['file' => $this->xlsx([['Bank', 'bank', 'abc']])]);

        $res->assertSessionHas('preview', fn ($p) => count($p['errors']) === 1 && str_contains($p['errors'][0], 'Accounts row 2'));
        $this->post(route('finance.opening-balances.apply'), ['batch_id' => 'x', 'payload' => session('preview')['payload']]);
        $this->assertSame(0, CashAccount::count());
    }

    public function test_excel_preview_then_apply(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('finance.opening-balances.preview'), ['file' => $this->xlsx([['Bank', 'bank', 0]])])
            ->assertSessionHas('preview', fn ($p) => $p['errors'] === []);
        $p = session('preview');
        $this->post(route('finance.opening-balances.apply'), ['batch_id' => $p['batch_id'], 'payload' => $p['payload']])->assertRedirect();

        $this->assertEquals(30000, (float) CashAccount::where('name', 'Bank')->value('current_balance'));
    }
}
