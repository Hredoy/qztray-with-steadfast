# Expense Investor Tag Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tag an optional investor on an expense and share that cost with them by profit share.

**Architecture:** A nullable `expenses.funder_id`, read by `FunderReport` (summary, position, statement). The expense
screens and the investor page show it. Cash ledger corrections stay in `ExpenseController`.

**Tech Stack:** Laravel, Inertia, Vue 3, PHPUnit.

**Spec:** docs/superpowers/specs/2026-12-20-expense-investor-design.md

## Global Constraints

- `profit_due = share% x max(0, sales profit - E)`; `profit` stays sales profit; `capital_due` is unchanged.
- Not yet spent = `max(0, contributed - stock bought - E)`.
- Field label: "Investor (optional)", default none. Untagged expenses are never counted against anyone.
- No mobile app, Profit report or dashboard changes. No new dependencies.
- Work on branch `feature/expense-investor`, not `main`. Do not stage the unrelated untracked files or `.aab`.

## Review Focus

- Expense larger than profit: profit due 0, not negative (Task 2 test).
- Expense outside the date filter: not counted in period figures (Task 2 test).
- Editing an expense whose investor was since deactivated: saves unchanged (Task 1 test).
- Saving an edit twice without changing the amount: no extra ledger row (Task 1 test).
- Expense with no cash account, edited or deleted: no ledger row (Task 1 test).

---

### Task 1: Store the investor tag and keep cash correct

**Files:**
- Create: `database/migrations/2026_12_20_100001_add_funder_id_to_expenses_table.php`
- Modify: `app/Models/Expense.php`, `app/Http/Controllers/ExpenseController.php`
- Modify: `resources/js/pages/expenses/{Create,Edit,Index}.vue`, `resources/js/pages/expenses/partials/ExpenseForm.vue`
- Test: `tests/Feature/Funding/ExpenseFunderTest.php`

**Interfaces:**
- Produces: `expenses.funder_id` (nullable FK to `funders`, `nullOnDelete`), `Expense::funder(): BelongsTo`,
  `funder_id` fillable.

- [ ] **Step 1: Write failing tests** (sign in as an admin the same way `FunderPagesTest` does)
  - `test_expense_stores_optional_investor`: POST `expenses.store` with `funder_id` saves it; without it saves null.
  - `test_deactivated_investor_stays_on_edit`: PUT with the unchanged, now inactive `funder_id` has no errors.
  - `test_cash_follows_edit_and_delete`: account balance 5000, store 1730 → 3270; update to 1000 → 4000; update to
    1000 again → ledger row count unchanged; delete → 5000.
  - `test_untracked_expense_posts_nothing`: store, update, delete without `cash_account_id` → 0 ledger rows.
- [ ] **Step 2:** `php artisan test --filter=ExpenseFunderTest` → FAIL (unknown column / balance wrong).
- [ ] **Step 3: Migration and model.**
- [ ] **Step 4: Controller.**
  - `validated(Request $request, ?int $currentFunderId = null)` adds `'funder_id' => ['nullable', Funder::rule($currentFunderId)]`.
  - `create` / `edit` pass `'funders' => Funder::options()` / `Funder::options($expense->funder_id)`; `index` loads `funder:id,name`.
  - `update(Request, Expense, CashLedgerService)`: in one transaction, lock the expense row; if it has a cash account and
    the amount changed, post `old - new` with `CashLedgerEntry::SOURCE_EXPENSE`.
  - `destroy(Expense, CashLedgerService)`: same transaction shape; post `+amount` for a cash-linked expense, then delete.
- [ ] **Step 5: Screens.** `ExpenseForm` gets prop `funders: { id: number; name: string }[]` and a select
  "Investor (optional)" bound to `form.funder_id`, first option "— None —" = `null`. `Create`/`Edit` pass it and add
  `funder_id` to `useForm`. `Index` gets an "Investor" column (`row.funder?.name ?? '—'`) and `colspan="8"`.
- [ ] **Step 6:** `php artisan test --filter=ExpenseFunderTest` → PASS.
- [ ] **Step 7: Commit** `feat(expenses): optional investor tag; fix cash on edit and delete`

### Task 2: Count the expense in investor figures

**Files:**
- Modify: `app/Services/Funding/FunderReport.php`
- Test: `tests/Feature/Funding/ExpenseFunderTest.php`; update `FunderReportTest.php` (key list), `FunderPositionTest.php` (bar keys)

**Interfaces:**
- Consumes: `expenses.funder_id` from Task 1.
- Produces:
  - `summary()` rows gain `expenses: float`, placed right after `profit`; date-ranged with `whereDate`.
  - `position()` gains `expenses: float`; bar keys are `recovered, in_stock, expenses, not_yet_spent`.
  - `statement()` rows gain kind `expense`: `ref` `#id`, `description` = category (underscores as spaces) plus
    `: description` if set, `amount` = expense amount, `money_in` and `money_out` 0 so stock totals do not change.
    Same-day order: with purchases. The owner gets only expenses tagged to the owner.

- [ ] **Step 1: Write failing tests** (copy the `funder` / `invoice` / `line` helpers' shape from `FunderReportTest`)
  - `test_cost_is_shared_by_profit_share`: 50% investor, sales profit 5000, tagged 1730 → `expenses` 1730,
    `profit` 5000, `profit_due` 1635, `capital_due` as without the expense.
  - `test_expense_over_profit_never_goes_negative`: profit 1000, expense 1730 → `profit_due` 0.
  - `test_period_filter_and_untagged`: expense dated outside the range and an untagged one → `expenses` 0.
  - `test_position_and_statement`: contributed 3000, expense 1730 → `not_yet_spent` 1270; statement has one `expense`
    row with amount 1730 and `running_stock_bought` 0.
- [ ] **Step 2:** `php artisan test tests/Feature/Funding` → new tests FAIL.
- [ ] **Step 3: Implement.** `overspent = max(0, invested + expenses - contributed)`; `recovered_pct` stays on `invested`.
- [ ] **Step 4:** `php artisan test tests/Feature/Funding` → PASS, including the two updated assertions.
- [ ] **Step 5: Commit** `feat(funding): share tagged expenses by profit share`

### Task 3: Show it on the investor page

**Files:**
- Modify: `resources/js/pages/funders/Show.vue`

**Interfaces:**
- Consumes: the `expenses` fields and `expense` kind from Task 2.

- [ ] **Step 1: Types and maps.** Add `expenses` to `Report` and `Position`; add `'expense'` to the statement kind and
  bar key unions; `kindLabels.expense = 'Expense'`, `kindFill`/`kindDot` use the `destructive` tone.
- [ ] **Step 2: Money bar.** `segMeta.expenses = { label: 'Expenses', bn: 'খরচ', swatch: 'bg-destructive/60' }`; legend
  grid `sm:grid-cols-2 xl:grid-cols-4`. The overspent note says "Stock bought and expenses", with their sum.
- [ ] **Step 3: Profit and owed.** Show "Expenses" after "Profit" in the period cards. When `o.expenses > 0` the profit
  share row reads `Profit share (X% of profit after BDT E expenses)`, and the profit caption says the same.
- [ ] **Step 4: Statement table.** New "Expense" column after "Stock bought" (`r.kind === 'expense' ? money(r.amount) : '—'`),
  with its footer total; description text mentions expenses.
- [ ] **Step 5:** `npm run build` → succeeds. Open an investor with a tagged expense and check all four places.
- [ ] **Step 6:** `php artisan test` → PASS; `graphify update .`
- [ ] **Step 7: Commit** `feat(funding): show expenses on the investor page`
