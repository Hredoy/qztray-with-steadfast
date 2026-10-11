<?php

namespace Tests\Feature\Purchasing;

use App\Models\CashAccount;
use App\Models\PurchaseImport;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\SupplierStatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPaymentStatementTest extends TestCase
{
    use RefreshDatabase;

    private function purchase(Supplier $s, string $date, float $total): PurchaseImport
    {
        return PurchaseImport::create(['original_filename' => 'x', 'supplier_id' => $s->id, 'invoice_date' => $date,
            'total_amount' => $total, 'amount_paid' => 0, 'due' => $total, 'status' => 'received']);
    }

    public function test_payment_allocates_oldest_first_posts_cash_and_stores_reference(): void
    {
        $this->actingAs(User::factory()->create());
        $s = Supplier::create(['name' => 'Acme']);
        $a = $this->purchase($s, '2026-01-01', 100);
        $b = $this->purchase($s, '2026-02-01', 100);
        $acc = CashAccount::create(['name' => 'Cash', 'type' => 'cash_in_hand', 'opening_balance' => 500, 'current_balance' => 500]);

        $this->post(route('suppliers.bulk-payment', $s), [
            'purchase_import_ids' => [$b->id, $a->id], 'amount' => 150, 'method' => 'bank', 'reference' => 'TRX9',
            'paid_at' => '2026-03-01', 'cash_account_id' => $acc->id,
        ])->assertRedirect();

        $this->assertSame(0.0, (float) $a->fresh()->due);
        $this->assertSame(50.0, (float) $b->fresh()->due);
        $this->assertSame(350.0, (float) $acc->fresh()->current_balance);
        $this->assertDatabaseHas('purchase_payments', ['supplier_id' => $s->id, 'reference' => 'TRX9']);
    }

    public function test_statement_running_balance_and_range_opening(): void
    {
        $this->actingAs(User::factory()->create());
        $s = Supplier::create(['name' => 'Acme']);
        $this->purchase($s, '2026-01-01', 100);
        $this->purchase($s, '2026-02-01', 200);
        $this->post(route('suppliers.bulk-payment', $s), ['purchase_import_ids' => [1], 'amount' => 40, 'paid_at' => '2026-01-15']);

        $st = app(SupplierStatementService::class)->build($s);
        $this->assertSame([100.0, 60.0, 260.0], array_column($st['rows'], 'balance'));
        $this->assertSame(260.0, $st['closing']);

        $ranged = app(SupplierStatementService::class)->build($s, '2026-02-01');
        $this->assertSame(60.0, $ranged['opening']);
        $this->assertSame(260.0, $ranged['closing']);

        $this->get(route('suppliers.statement', $s))->assertOk()
            ->assertInertia(fn ($p) => $p->component('suppliers/Statement')->where('statement.closing', 260));
        $this->get(route('suppliers.statement.pdf', $s))->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
