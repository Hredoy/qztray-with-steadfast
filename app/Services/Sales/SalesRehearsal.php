<?php

namespace App\Services\Sales;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\Inventory\StockTakeService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 55: scripted sales scenarios with inventory enforcement ON. Writes real rows, so the caller MUST wrap run() in a
 * transaction it rolls back (erp:rehearse-sales) or run on a throwaway DB (tests). Each scenario is followed by the
 * invariant check + "sum(reserved) == reserved on open invoices".
 */
class SalesRehearsal
{
    private CashAccount $acc;

    private Customer $cust;

    /** @var array<string,ProductVariant> */
    private array $v = [];

    private array $rows = [];

    public function __construct(private SaleCreator $sales, private InvoiceFulfillment $ful, private SaleReturnService $returns, private StockTakeService $takes) {}

    /** @return array<int,array{scenario:string,ok:bool,detail:string}> */
    public function run(): array
    {
        $enforce = config('features.inventory_enforce');
        config(['features.inventory_enforce' => true]);
        $user = Auth::user() ?? User::first();
        $user && Auth::setUser($user);
        try {
            $this->setup();
            $legacy = $this->legacyInvoice();
            $legacyHash = $this->hash($legacy->fresh());

            $this->scenario('baseline: stock count applied', fn () => $this->level('A', 10, 0));
            $this->scenario('sell reserves stock', function () {
                $this->sell('A', 3);
                $this->level('A', 10, 3);
            });
            $this->scenario('cancel releases reservation', function () {
                $this->ful->cancel(Invoice::latest('id')->first(), 'rehearsal');
                $this->level('A', 10, 0);
            });
            $this->scenario('ship deducts stock', function () {
                $this->ship($this->sell('A', 2));
                $this->level('A', 8, 0);
            });
            $this->scenario('return restock', function () {
                $inv = $this->ship($this->sell('A', 1));
                $this->returns->create($inv, [$inv->items()->first()->id => ['qty' => 1, 'condition' => 'restock']], 'rehearsal', 'cash_account', null, $this->acc->id);
                $this->level('A', 8, 0);
            });
            $this->scenario('return damaged', function () {
                $inv = $this->ship($this->sell('A', 1));
                $this->returns->create($inv, [$inv->items()->first()->id => ['qty' => 1, 'condition' => 'damaged']], 'rehearsal', 'customer_credit');
                $this->level('A', 7, 0);
                $this->eq(StockLevel::where('product_variant_id', $this->v['A']->id)->value('damaged'), 1);
            });
            $this->scenario('partial return', function () {
                $inv = $this->ship($this->sell('B', 4));
                $this->returns->create($inv, [$inv->items()->first()->id => ['qty' => 1]], 'rehearsal', 'cash_account', null, $this->acc->id);
                $this->level('B', 7, 0);
                $this->eq($this->returns->returnable($inv->items()->first()), 3);
            });
            $this->scenario('exchange', function () {
                $inv = $this->ship($this->sell('B', 1));
                [, $new] = $this->returns->exchange($inv, [$inv->items()->first()->id => ['qty' => 1]], ['delivery_type' => 2], ['items' => [['product_variant_id' => $this->v['A']->id, 'qty' => 1]]]);
                $this->eq((float) $new->due_amount, 0.0);
                $this->level('B', 7, 0);
                $this->level('A', 7, 1);
            });
            $this->scenario('oversold attempt blocked', function () {
                $before = Invoice::count();
                try {
                    $this->sell('A', 999);
                    throw new \RuntimeException('oversell was accepted');
                } catch (ValidationException) {
                }
                $this->eq(Invoice::count(), $before);
                $this->level('A', 7, 1);
            });
            $this->scenario('last unit: second sale rejected', function () {
                $this->sell('C', 1);
                try {
                    $this->sell('C', 1);
                    throw new \RuntimeException('second sale of the last unit was accepted');
                } catch (ValidationException) {
                }
                $this->level('C', 1, 1);
            });
            $this->scenario('illegal transition rejected', function () {
                $inv = $this->ship($this->sell('B', 1));
                try {
                    $this->ful->cancel($inv);
                    throw new \RuntimeException('shipped invoice was cancelled');
                } catch (IllegalFulfillmentTransition) {
                }
                $this->level('B', 6, 0);
            });
            $this->scenario('legacy invoices untouched', fn () => $this->eq($this->hash($legacy->fresh()), $legacyHash));
            $this->scenario('customer ledger consistent', function () {
                $c = $this->cust->fresh();
                $dues = (float) Invoice::where('customer_id', $c->id)->where('stock_state', '!=', 'legacy')->where('fulfillment_status', '!=', 'cancelled')->sum('due_amount');
                $bal = (float) DB::table('customer_ledger')->where('customer_id', $c->id)->sum(DB::raw('debit - credit'));
                // Money paid on a cancelled sale stays on the ledger as credit (no refund flow for cancels yet).
                $held = (float) Invoice::where('customer_id', $c->id)->where('fulfillment_status', 'cancelled')->sum('paid_amount');
                $this->eq(round($bal, 2), round($dues - (float) $c->credit_balance - $held, 2), 'ledger balance vs dues - credit');
            });
            $this->scenario('cash ledger consistent', function () {
                $a = $this->acc->fresh();
                $this->eq(round((float) $a->current_balance, 2), round((float) $a->opening_balance + (float) CashLedgerEntry::where('cash_account_id', $a->id)->sum('amount'), 2), 'cash balance vs ledger');
            });
        } finally {
            config(['features.inventory_enforce' => $enforce]);
        }

        return $this->rows;
    }

    private function setup(): void
    {
        $p = Product::create(['name' => 'Rehearsal item']);
        $counts = [];
        foreach (['A' => 10, 'B' => 10, 'C' => 1] as $k => $qty) {
            $this->v[$k] = ProductVariant::create(['product_id' => $p->id, 'variant_name' => $k, 'sku' => 'REH-'.$k.'-'.uniqid(), 'sale_price' => 100, 'last_cost' => 60, 'stock' => 0]);
            $counts[$this->v[$k]->id] = $qty;
        }
        $this->takes->apply($this->takes->draft($counts, 'rehearsal'));
        $this->acc = CashAccount::create(['name' => 'Rehearsal box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->cust = Customer::create(['name' => 'Rehearsal', 'phone' => '01700000000']);
    }

    private function legacyInvoice(): Invoice
    {
        $i = Invoice::create(['name' => 'Legacy', 'phone' => '01711111111', 'address' => 'x', 'delivery_type' => 2, 'total' => 500, 'instruction' => 'old']);
        $i->forceFill(['stock_state' => 'legacy', 'fulfillment_status' => 'delivered'])->save();

        return $i;
    }

    private function hash(Invoice $i): string
    {
        return md5(json_encode($i->getAttributes())).'|'.$i->items()->count();
    }

    private function sell(string $key, int $qty): Invoice
    {
        return $this->sales->create(
            ['name' => 'Rehearsal', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $this->cust->id],
            ['items' => [['product_variant_id' => $this->v[$key]->id, 'qty' => $qty]], 'payments' => [['amount' => $qty * 100, 'method' => 'cash', 'cash_account_id' => $this->acc->id]]],
        );
    }

    private function ship(Invoice $i): Invoice
    {
        $this->ful->startFulfilling($i);
        $this->ful->ship($i);
        $this->ful->deliver($i);

        return $i->fresh();
    }

    private function level(string $key, int $onHand, int $reserved): void
    {
        $l = StockLevel::where('product_variant_id', $this->v[$key]->id)->first();
        $this->eq([$l->on_hand, $l->reserved], [$onHand, $reserved], "stock {$key} (on_hand, reserved)");
    }

    private function eq($actual, $expected, string $what = 'value'): void
    {
        if ($actual != $expected) {
            throw new \RuntimeException("{$what}: expected ".json_encode($expected).', got '.json_encode($actual));
        }
    }

    private function scenario(string $name, \Closure $fn): void
    {
        try {
            $fn();
            $this->eq(Artisan::call('erp:check-invariants'), 0, 'erp:check-invariants exit code');
            $reserved = (int) StockLevel::sum('reserved');
            $open = (int) DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')->where('invoices.stock_state', 'reserved')->sum('invoice_items.qty');
            $this->eq($reserved, $open, 'sum(reserved) vs reserved on open invoices');
            $this->rows[] = ['scenario' => $name, 'ok' => true, 'detail' => ''];
        } catch (\Throwable $e) {
            $this->rows[] = ['scenario' => $name, 'ok' => false, 'detail' => $e->getMessage()];
        }
    }
}
