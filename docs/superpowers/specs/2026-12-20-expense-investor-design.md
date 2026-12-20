# Tag an investor on an expense (share the cost)

## Why
Packaging items (1730 taka) were bought with investor money. It must be logged as an expense, optionally tagged to an
investor, come out of that investor's money, and be shared with them.

## Goals / non-goals
- Goal: optional investor on any expense; investor page and statement show it; cost is shared by profit share.
- Non-goals: mobile app, splitting one expense across several investors, spreading untagged expenses over investors,
  changing the Profit report or dashboard (they already subtract every expense).

## Approaches
1. **Share the cost (picked):** subtract tagged expenses from the investor's profit before splitting.
2. Unspent money only: shows where the money went, but the investor's profit is not reduced.
3. Investor pays all: the full amount comes off what is owed.

## Design
**Data.** `expenses.funder_id`, nullable, `nullOnDelete`. Existing rows stay untagged.

**Form and list.** "Investor (optional)" select on New and Edit (`Funder::options()`, `Funder::rule()`), default none.
The expense list shows the name.

**Money rules** (`FunderReport`), for one investor, `E` = their tagged expenses in the period:
- `profit_due = share% x max(0, sales profit - E)`
- `profit` stays sales profit, so investors' profit still adds up to the Profit report. New field `expenses = E`.
- `capital_due` is unchanged.
- Not yet spent = `max(0, contributed - stock bought - E)`; overspent is the other side.

Example, 50% share, sales profit 5000: before, profit due 2500. After the 1730 expense, 50% of 3270 = 1635 (865 less).

**Investor page.** Statement gets an "Expense" row (money out). The money bar gets an "Expenses" segment. The summary
shows expenses between profit and profit share.

**Edge cases.**
- Expenses bigger than profit: profit due is 0, never negative, and capital due is not touched. All-time figures are
  computed from totals, so later profit absorbs the rest first.
- Expense added after profit was already paid: owed can go below zero; later profit offsets it.
- Investor with 0% share: owed does not change; the expense still comes out of not-yet-spent money.
- Owner tagged, or no investor: nothing is owed either way.
- "Paid From" is independent of the investor tag.

**Bug fixed along the way** (`ExpenseController`): for cash-linked expenses, delete returns the amount to the cash
account, and changing the amount posts the difference. Both are ledger rows in one transaction with the expense change.
Expenses already deleted or edited before this fix are not repaired.

## Tests
One feature test: profit due with a tagged expense (including expense > profit), and the cash balance after edit and
delete.
