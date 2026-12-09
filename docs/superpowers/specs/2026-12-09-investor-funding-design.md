# Investor funding and separate profit — design (v2: product tag)

Status: revised after the owner chose product tagging. Date: 2026-12-09. Supersedes the stock-lot design.

## Intent and why
Stock is bought with mixed money (owner cash plus one or more investors). The owner needs sales and profit reported separately per investor, and needs to know what each investor is owed, without splitting the single cash pool.

## Goals
- Every product is tagged with a funder (owner or any investor). A purchase sets the tag on its products automatically; the tag can also be changed by hand at any time, one product or many.
- Each sale line remembers the funder at the moment of sale, so changing a tag later never rewrites past profit.
- Reports per funder: invested in stock, stock still unsold, units/revenue/cost/profit sold, capital returned, profit paid, amount owed.
- Per-investor deal terms, editable: capital back only / profit share only / both (with a %).
- Payouts to investors are recorded and come out of existing cash accounts. Dashboard shows free cash (cash pool minus owed).

## Non-goals
- No separate cash accounts per investor.
- No tracking of mixed stock: when a product is restocked with a different funder, the product is re-tagged and leftover old units count under the new tag (accepted by the owner).
- No split purchases (one funder per purchase), no per-line funder on purchases.
- Losses (stock-take, damage) are not attributed to a funder.
- No change to how invoices, prices or existing profit totals are computed. Mobile screens later.

## Anti-goals
- Existing profit and stock numbers must not change.
- Saving a sale must never fail because of funder tagging.

## Constraints (from the code)
- Invoice items are created in several places (sales, POS, mobile, exchanges); tagging must hook the `InvoiceItem` model so no caller changes.
- Profit eligibility rules live in `ProfitReport` (cancelled/returned excluded, preorders only once delivered) and must be reused.
- Cash moves through `CashLedgerService`; roles use the `finance.manage` permission.

## Approaches
- **Stock lots (previous design):** exact for mixed restocks, but touches stock deduction. Rejected by the owner as too complex.
- **Product tag with snapshot on the sale line (chosen):** simple, sales code untouched. Weakness: leftover units after a different-funder restock.
- **Product tag plus a warning on different-funder restock:** not chosen; can be added later.

## Design
**Data**
- `funders`: name, `is_owner`, `return_capital` (bool), `profit_share_pct` (0–100), active, notes. One owner row (share 100%, no capital return) and one seeded "Investor 1" (the old investor).
- `products.funder_id` (FK funders, not null after backfill). `purchase_imports.funder_id` (FK, default owner). `invoice_items.funder_id` (snapshot).
- `funder_ledger_entries`: funder, type (`capital_in`, `capital_returned`, `profit_paid`, `adjustment`), amount, date, cash account, notes. `capital_transactions.funder_id` nullable.

**Behaviour**
- Receiving a purchase sets `funder_id` on every product on that purchase to the purchase's funder.
- `InvoiceItem` creating hook: `funder_id` = the variant's product funder, else owner.
- Changing a product's funder (single or bulk) can optionally also update `funder_id` on that product's past invoice lines (checked by default on the bulk screen, used to fix history right after go-live).
- Migration: create owner + Investor 1; every existing product → Investor 1; every existing invoice item → its product's funder (owner when no product).
- Per funder: revenue = `line_total − tax_amount`, cost = `qty × cost_snapshot`, profit = revenue − cost over invoice items with that `funder_id`, on invoices passing `ProfitReport` eligibility (returns net out through the existing sale-return flow only as `ProfitReport` handles them today). In-stock cost = Σ on-hand × (avg_cost ?? last_cost ?? cost_price) for variants of the funder's products. Invested = Σ received purchase cost of purchases tagged to the funder.
- `capital_due = return_capital ? cost : 0`; `profit_due = max(0, profit) × share%`; `owed = capital_due + profit_due − paid + adjustments`; owner row never owes.
- Free cash = cash accounts balance − Σ owed.

**Screens (web, `finance.manage`)**: funders list/edit/detail (report, ledger, pay, capital-in); funder select on the purchase form; funder select on the product form; bulk "assign products to funder" screen; dashboard free-cash card.

## Calls I made (please check)
- Tag is on the product, not the variant.
- One funder per purchase; the purchase's funder overwrites the product tag on receive.
- Terms edited on the funder apply to everything not yet paid out.
- Profit due is clamped at 0 per funder.
- Past sales get their snapshot from the product's tag at migration time; the bulk screen can fix history afterwards.

## Left to the builder
Column types/indexes, UI layout, test details, how sale returns net out in the per-funder query (must agree with `ProfitReport`).
