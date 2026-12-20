<?php

namespace Tests\Feature\Funding;

use App\Services\Funding\FunderReport;
use Tests\TestCase;

/** FunderReport::position(): plain-language figures derived only from one summary() row. */
class FunderPositionTest extends TestCase
{
    private function row(array $over = []): array
    {
        return array_merge([
            'contributed' => 1000, 'invested' => 800, 'cost' => 200, 'revenue' => 300, 'profit' => 100, 'sold_qty' => 4, 'in_stock_cost' => 600,
        ], $over);
    }

    public function test_recovered_is_cost_of_sold_goods_out_of_money_spent_on_stock(): void
    {
        $p = FunderReport::position($this->row());

        $this->assertEquals(200, $p['recovered']);
        $this->assertEquals(25.0, $p['recovered_pct']);
        $this->assertEquals(300, $p['money_back']);
        $this->assertEquals(100, $p['profit']);
        $this->assertEquals(600, $p['in_stock']);
        $this->assertEquals(200, $p['not_yet_spent']);
        $this->assertEquals(0, $p['overspent']);
    }

    public function test_recovered_pct_is_null_when_nothing_spent(): void
    {
        $p = FunderReport::position($this->row(['invested' => 0, 'cost' => 0]));

        $this->assertNull($p['recovered_pct']);
        $this->assertEquals(1000, $p['not_yet_spent']);
    }

    public function test_not_yet_spent_never_negative_and_overspent_reported(): void
    {
        $p = FunderReport::position($this->row(['contributed' => 500, 'invested' => 800]));

        $this->assertEquals(0, $p['not_yet_spent']);
        $this->assertEquals(300, $p['overspent']);
    }

    public function test_bar_splits_into_recovered_unsold_and_unspent_with_shares(): void
    {
        $p = FunderReport::position($this->row());

        $this->assertSame(['recovered', 'in_stock', 'expenses', 'not_yet_spent'], array_column($p['bar'], 'key'));
        $this->assertEquals([200, 600, 0, 200], array_column($p['bar'], 'amount'));
        $this->assertEquals([20.0, 60.0, 0.0, 20.0], array_column($p['bar'], 'pct'));
        $this->assertEquals(1000, $p['bar_total']);
    }

    public function test_empty_row_gives_zero_bar_without_division_errors(): void
    {
        $p = FunderReport::position($this->row(['contributed' => 0, 'invested' => 0, 'cost' => 0, 'revenue' => 0, 'profit' => 0, 'in_stock_cost' => 0]));

        $this->assertEquals([0, 0, 0, 0], array_column($p['bar'], 'pct'));
        $this->assertEquals(0, $p['bar_total']);
    }

    public function test_negative_inputs_do_not_produce_negative_bar_segments(): void
    {
        $p = FunderReport::position($this->row(['cost' => -50, 'in_stock_cost' => -10]));

        $this->assertEquals([0, 0, 0, 200], array_column($p['bar'], 'amount'));
    }
}
