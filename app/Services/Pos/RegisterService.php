<?php

namespace App\Services\Pos;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 80: a cashier's shift. One open register per user. Expected cash is what should be in the drawer: the opening float
 * plus cash taken on the shift's sales minus cash refunded on them; closing records the count and the difference.
 */
class RegisterService
{
    public function current(?User $user): ?RegisterSession
    {
        return $user ? RegisterSession::where('user_id', $user->id)->whereNull('closed_at')->latest('id')->first() : null;
    }

    public function open(User $user, CashAccount $drawer, float $openingFloat): RegisterSession
    {
        if ($openingFloat < 0) {
            throw ValidationException::withMessages(['opening_float' => 'The opening float cannot be negative.']);
        }

        return DB::transaction(function () use ($user, $drawer, $openingFloat) {
            // Serialise on the user row so a double click cannot open two shifts.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->current($user)) {
                throw ValidationException::withMessages(['register' => 'You already have an open register. Close it first.']);
            }

            return RegisterSession::create(['user_id' => $user->id, 'cash_account_id' => $drawer->id, 'opening_float' => round($openingFloat, 2), 'opened_at' => now()]);
        });
    }

    /** @return array{sales: int, total: float, by_method: array<string,float>, cash_in: float, cash_refunded: float, expected_cash: float, opening_float: float} */
    public function summary(RegisterSession $s): array
    {
        $invoices = Invoice::where('register_session_id', $s->id)->countsAsOrder();
        $payments = InvoicePayment::whereIn('invoice_id', Invoice::where('register_session_id', $s->id)->select('id'));
        $byMethod = (clone $payments)->where('type', '!=', 'refund')->selectRaw("COALESCE(method, 'other') as m, SUM(amount) as total")->groupBy('m')->pluck('total', 'm')->map(fn ($v) => round((float) $v, 2))->all();
        $cashIn = round((float) ($byMethod['cash'] ?? 0), 2);
        $refunded = round((float) (clone $payments)->where('type', 'refund')->where('method', 'cash')->sum('amount'), 2);

        return [
            'sales' => (clone $invoices)->count(), 'total' => round((float) (clone $invoices)->sum('grand_total'), 2), 'by_method' => $byMethod, 'cash_in' => $cashIn,
            'cash_refunded' => $refunded, 'opening_float' => (float) $s->opening_float, 'expected_cash' => round((float) $s->opening_float + $cashIn - $refunded, 2),
        ];
    }

    public function close(RegisterSession $session, float $counted, ?string $notes = null): RegisterSession
    {
        if ($counted < 0) {
            throw ValidationException::withMessages(['counted_cash' => 'The counted cash cannot be negative.']);
        }

        return DB::transaction(function () use ($session, $counted, $notes) {
            $s = RegisterSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $s->isOpen()) {
                throw ValidationException::withMessages(['register' => 'This register is already closed.']);
            }
            $expected = $this->summary($s)['expected_cash'];
            $s->update(['closed_at' => now(), 'expected_cash' => $expected, 'counted_cash' => round($counted, 2), 'variance' => round($counted - $expected, 2), 'notes' => $notes]);

            return $s->fresh();
        });
    }
}
