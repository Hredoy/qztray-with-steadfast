# Investor funding — go-live runbook

Follow these steps in order on the live database (`scoopysheet`).

1. **Back up the database first.** Take a full dump, and check that the dump file can be read, before you continue.
2. **Run the migration at a quiet time.** `php artisan migrate` creates `funders` and `funder_ledger_entries`. It also adds a
   `funder_id` foreign key to `products`, `purchase_imports`, `invoice_items` and `capital_transactions`. On MySQL,
   adding these foreign keys can lock `invoice_items` and `products` for a short time, so avoid busy sales hours.
   The migration does three things:
   - It creates the **Owner** funder (100% profit, no capital return).
   - It creates **Investor 1**, which owes nothing at first (no capital return, 0% profit share).
   - It tags every existing product, and each past sale line through its product, to Investor 1. Sale lines with no
     product go to the owner. Existing purchases keep an empty funder.
3. **Set Investor 1's real terms.** Open Investors → Investor 1 → Edit terms, and set "Return capital" and the profit
   share %. Until you do this, Investor 1 is owed nothing.
4. **Move products that are not Investor 1's.** Open Investors → Assign products, select the products, and pick the
   correct funder (the owner, or a new investor). Tick **"also update past sales"** so their past sales move as well.
5. **Record opening balances and past repayments.** Use the "Opening balance / adjustment" form on the investor's
   page. A negative amount means money already repaid (for example, before go-live). A positive amount means extra
   money owed. No cash moves.
6. **Check the dashboard's free-cash card** (cash minus what is owed to investors). If it looks wrong, check the
   investor's terms and adjustments before you record any payout.

## Rules to know
- **No funder (NULL) means the owner.** A product, sale line or purchase with no funder counts as the owner's in
  every report.
- **Receiving a purchase retags its products** to that purchase's funder, but only when the purchase has a funder. The
  manual purchase form and the AI-import confirm screen both let you pick one (the manual form defaults to the owner; the import screen defaults to "Not specified"). Purchases
  with no funder do not change any product's tag. These are mobile imports, quotation purchase orders, open purchases
  from before go-live, and imports confirmed as "Not specified". New products from these purchases stay with no
  funder (the owner).
- A retag never moves past sales unless you tick "also update past sales" on the Assign screen.
- Payouts are limited. A capital payout cannot be more than the capital still due, plus any net positive adjustment.
  A profit payout cannot be more than the profit still due. Neither can be more than the total owed.
