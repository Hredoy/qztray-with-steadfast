<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashLedgerEntry extends Model
{
    public const SOURCE_SALE = 'sale';

    public const SOURCE_SALE_RETURN = 'sale_return';
    public const SOURCE_PREORDER_REFUND = 'preorder_refund';
    /** Day 54: money collected from a customer against due invoices (source_id = customer id). */
    public const SOURCE_CUSTOMER_PAYMENT = 'customer_payment';

    public const SOURCE_PURCHASE_PAYMENT = 'purchase_payment';

    public const SOURCE_EXPENSE = 'expense';

    public const SOURCE_ASSET_PURCHASE = 'asset_purchase';

    public const SOURCE_CAPITAL = 'capital';

    public const SOURCE_OPENING = 'opening';

    /** Money paid out to an investor (source_id = funder ledger entry id). */
    public const SOURCE_FUNDER_PAYMENT = 'funder_payment';

    protected $fillable = ['cash_account_id', 'source_type', 'source_id', 'amount', 'balance_after'];

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }
}
