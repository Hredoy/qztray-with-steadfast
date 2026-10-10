<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_walk_in_invoice_requires_payment_method(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->post(route('invoices.store'), [
            'name' => 'Walk-in Customer',
            'phone' => '01700000000',
            'address' => 'Shop counter',
            'delivery_type' => 1,
            'total' => '500',
        ]);

        $response->assertSessionHasErrors('payment_method');
    }

    public function test_walk_in_invoice_posts_to_cash_ledger(): void
    {
        $this->actingAs(User::factory()->create());
        $account = CashAccount::create(['name' => 'Cash Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);

        $this->post(route('invoices.store'), [
            'name' => 'Walk-in Customer',
            'phone' => '01700000000',
            'address' => 'Shop counter',
            'delivery_type' => 1,
            'payment_method' => 'cash',
            'cash_account_id' => $account->id,
            'total' => '500',
        ])->assertRedirect();

        $this->assertEquals(500, $account->fresh()->current_balance);
        $this->assertDatabaseHas('cash_ledger_entries', [
            'cash_account_id' => $account->id,
            'source_type' => 'sale',
            'amount' => 500,
        ]);
    }

    public function test_product_duplicate_warning_before_force_create(): void
    {
        $this->actingAs(User::factory()->create());
        Product::create(['name' => 'Wireless Mouse']);

        $response = $this->post(route('products.store'), ['name' => 'Wireless Mouse ']);

        $response->assertSessionHasErrors('duplicate');
        $this->assertDatabaseCount('products', 1);

        $this->post(route('products.store'), ['name' => 'Wireless Mouse ', 'force_create' => 1])
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseCount('products', 2);
    }

    public function test_stock_adjustment_logs_before_after_and_reason(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $product = Product::create(['name' => 'Bluetooth Speaker']);
        $variant = $product->variants()->create(['stock' => 10, 'cost_price' => 100, 'sale_price' => 150]);

        $this->post(route('product-variants.adjust-stock', $variant), [
            'new_stock' => 7,
            'reason' => 'Physical count 2026-09-24',
        ])->assertRedirect();

        $this->assertEquals(7, $variant->fresh()->stock);
        $this->assertDatabaseHas('stock_adjustments', [
            'product_variant_id' => $variant->id,
            'previous_stock' => 10,
            'new_stock' => 7,
            'difference' => -3,
            'user_id' => $user->id,
        ]);
    }

    public function test_purchase_import_confirm_applies_landed_cost_to_variant(): void
    {
        $this->actingAs(User::factory()->create());

        $import = PurchaseImport::create([
            'original_filename' => 'invoice.pdf',
            'supplier' => 'MoveOn',
            'total_amount' => 1000,
            'status' => 'pending',
        ]);

        $item = $import->items()->create([
            'product_name' => 'Phone Case',
            'quantity' => 10,
            'unit_cost' => 100,
            'total_cost' => 1000,
        ]);

        $import->purchaseCosts()->create(['type' => 'china_to_bd_freight', 'amount' => 200]);

        $this->post(route('purchase-imports.confirm', $import), [
            'items' => [[
                'id' => $item->id,
                'product_name' => 'Phone Case',
                'variant_name' => null,
                'sku' => null,
                'quantity' => 10,
                'unit_cost' => 100,
                'total_cost' => 1000,
            ]],
        ])->assertRedirect(route('purchase-imports.index'));

        $variant = ProductVariant::where('product_id', Product::where('name', 'Phone Case')->first()->id)->first();

        // landed cost = (1000 + 200) / 10 = 120 per unit
        $this->assertEquals(120, (float) $variant->cost_price);
    }

    public function test_bulk_payment_allocates_oldest_invoice_first_and_records_shortfall(): void
    {
        $supplier = Supplier::create(['name' => 'MoveOn']);

        $older = PurchaseImport::create([
            'original_filename' => 'a.pdf', 'supplier_id' => $supplier->id,
            'invoice_date' => '2026-01-01', 'total_amount' => 300, 'due' => 300, 'status' => 'confirmed',
        ]);
        $newer = PurchaseImport::create([
            'original_filename' => 'b.pdf', 'supplier_id' => $supplier->id,
            'invoice_date' => '2026-02-01', 'total_amount' => 300, 'due' => 300, 'status' => 'confirmed',
        ]);

        // Pays 400 total against 600 due — should fully clear the older invoice (300)
        // and partially clear the newer one (100), leaving 200 due on the newer invoice.
        app(PurchasePaymentService::class)->recordBulkPayment(
            $supplier,
            [$older->id, $newer->id],
            400,
            'cash',
            '2026-03-01',
            null
        );

        $this->assertEquals(0, (float) $older->fresh()->due);
        $this->assertEquals(200, (float) $newer->fresh()->due);
    }

    public function test_expense_creation_debits_cash_account(): void
    {
        $this->actingAs(User::factory()->create());
        $account = CashAccount::create(['name' => 'Cash Box', 'type' => 'cash_in_hand', 'opening_balance' => 1000, 'current_balance' => 1000]);

        $this->post(route('expenses.store'), [
            'category' => 'rent',
            'amount' => 300,
            'date' => '2026-09-24',
            'is_recurring' => false,
            'cash_account_id' => $account->id,
        ])->assertRedirect(route('expenses.index'));

        $this->assertEquals(700, $account->fresh()->current_balance);
    }

    public function test_asset_creation_debits_cash_account(): void
    {
        $this->actingAs(User::factory()->create());
        $account = CashAccount::create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 5000, 'current_balance' => 5000]);

        $this->post(route('assets.store'), [
            'name' => 'Printer',
            'cost' => 1500,
            'purchase_date' => '2026-09-24',
            'cash_account_id' => $account->id,
        ])->assertRedirect(route('assets.index'));

        $this->assertEquals(3500, $account->fresh()->current_balance);
        $this->assertDatabaseHas('assets', ['name' => 'Printer', 'status' => 'in_use']);
    }

    public function test_cash_account_opening_balance_posts_capital_transaction(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('cash-accounts.store'), [
            'name' => 'Cash Box',
            'type' => 'cash_in_hand',
            'opening_balance' => 20000,
        ])->assertRedirect(route('cash-accounts.index'));

        $account = CashAccount::first();
        $this->assertEquals(20000, (float) $account->current_balance);
        $this->assertDatabaseHas('capital_transactions', [
            'cash_account_id' => $account->id,
            'type' => 'deposit',
            'amount' => 20000,
            'notes' => 'Opening Capital',
        ]);
    }
}
