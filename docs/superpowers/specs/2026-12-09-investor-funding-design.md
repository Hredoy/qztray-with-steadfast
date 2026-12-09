# Investor funding and separate profit — design

Status: draft for approval. Date: 2026-12-09.

## Intent and why
Stock is bought with mixed money: the owner's cash plus one or more investors' cash. Today the system has one cash pool and one stock pool, so it cannot say whose money bought what, how much each investor's stock sold, or what each is owed. The owner needs that to settle with investors, and does not want to run separate cash accounts.

## Goals
- Every unit of stock remembers which funder paid for it (owner or any investor; any number of investors).
- Reports per funder: invested, stock still unsold, units/revenue/cost/profit from sales, capital returned, profit paid, amount currently owed.
- Each investor has editable deal terms: capital back only / profit share only / both (with a profit-share %).
- Settlements (paying an investor) are recorded and come out of the existing cash accounts.
- Show "free cash": cash pool minus what is owed to investors.

## Non-goals
- No separate cash accounts per investor (the pool stays one).
- No change to how existing invoices, prices or current profit totals are computed.
- No choosing a funder at sale time; sales consume stock in a fixed order.
- No tax or legal accounting. Mobile app screens are a later step (web first).

## Anti-goals
- Existing profit and stock numbers must not change after the migration.
- A sale must never fail because of lot tracking where plain stock would succeed.

## Constraints (from the code today)
- `InventoryService` is the single writer of stock levels and movements; all sales, returns, purchases, stock-takes and preorders go through it. Lot tracking hooks in there.
- Invoice items already store `cost_snapshot`; stock is deducted at start of fulfilling/shipment (`InvoiceFulfillment`).
- Purchases are received through `PurchaseReceivingService`; cash moves through `CashLedgerService`; `capital_transactions` already exists per cash account.

## Approaches
- **A. Owner tag on the product.** Simple, but wrong once the same product is restocked with different money.
- **B. Funder tag on each purchase, tracked as stock lots, consumed oldest-first (FIFO).** Correct for mixed restocks. The cash pool is untouched.
- **C. Investor ledger and settlement on top of B.** Tracks money in, capital returned, profit paid, and what is owed.
- **Chosen by the owner: B and C together.**

## Design
**Data**
- `funders`: name, `is_owner`, `return_capital` (bool), `profit_share_pct` (0–100), active, notes. The owner is one funder row (profit share 100%, no capital return).
- `purchase_import_funders`: purchase → funder → share % (sums to 100; default 100% owner). Allows 60/40 splits.
- `stock_lots`: variant, warehouse, funder, purchase, qty_received, qty_remaining, unit_cost, received_at. Created on receipt, one lot per funder share.
- `stock_lot_allocations`: lot, invoice item (or adjustment), qty, unit_cost. Written when stock is deducted; reversed on cancel, return, and invoice-line edits (restock then re-deduct).
- `funder_ledger_entries`: funder, type (`capital_in`, `capital_returned`, `profit_paid`, `adjustment`), amount, date, cash account, notes. Paying an investor also writes the normal cash-ledger outflow.
- Add nullable `funder_id` to `capital_transactions` so investor cash deposits show up in the funder's totals.

**Behaviour**
- Receiving a purchase creates lots from its funder splits. Purchase returns reduce that purchase's lots.
- Sales, stock-take losses and damages consume lots FIFO. Losses are borne by the funder whose lot they came from.
- Per funder, from allocations: cost recovered = allocated qty × lot cost; profit = line revenue (after discount, before tax and shipping) − cost.
- Owed to an investor = (cost recovered if `return_capital`) + (profit × share % if share > 0) − already paid out. Owner profit = total profit − investors' shares.
- Profit is counted when the invoice counts as sold in the existing `ProfitReport`; the builder should reuse that definition.
- Free cash = total cash accounts balance − total owed to investors.

**Migration of existing stock**
- One-time screen: pick which products belong to which funder. Default is the old investor for everything, with the new-investor products (Bun Maker … Banana Brush Holder) reassigned in that screen. Current on-hand becomes one opening lot per variant at current cost.
- Invariant check (command + test): per variant and warehouse, sum of lot qty_remaining = stock level on_hand.

**Screens (web)**
- Funders list/edit (name, terms).
- Funder picker/split on the purchase form (default owner).
- Investor report: per-funder summary, drill down by product, ledger, "Record payment".
- Dashboard card for free cash.

## Calls I made (please check)
- Funders are unlimited and each has independent terms; the owner is just another funder.
- Terms are edited on the funder and apply to everything not yet paid out (not frozen per lot).
- Funding is set per purchase, not per line.
- Losses (stock-take, damage) reduce the owning funder's profit.
- Revenue for profit excludes tax and shipping.
- Mobile later.

## Left to the builder
Exact table/column types, indexes, FIFO locking under concurrent sales, UI layout, test plan, and the report definition details above.
