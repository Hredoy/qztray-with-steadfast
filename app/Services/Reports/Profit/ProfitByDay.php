<?php

namespace App\Services\Reports\Profit;

use Illuminate\Support\Collection;

class ProfitByDay extends ProfitReport
{
    public static function key(): string
    {
        return 'profit.by_day';
    }

    public function title(): string
    {
        return 'Profit by day';
    }

    public function columns(): array
    {
        return array_merge([['key' => 'day', 'label' => 'Day', 'type' => 'date']], $this->moneyColumns());
    }

    protected function rows(array $f): Collection
    {
        $day = $this->dayExpr('invoices.created_at');

        return $this->lines($f)->selectRaw("{$day} as day, ".$this->sums())->groupBy('day')->orderBy('day')->get()
            ->map(fn ($r) => ['day' => $r->day] + $this->money($r));
    }
}
