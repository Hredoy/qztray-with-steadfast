<?php

namespace Tests\Unit\Erp;

use App\Services\Sales\SaleTotalsCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SaleTotalsCalculatorTest extends TestCase
{
    public static function fixtures(): array
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../../fixtures/sale-totals-cases.json'), true);

        return array_combine(array_column($cases, 'name'), array_map(fn ($c) => [$c], $cases));
    }

    #[DataProvider('fixtures')]
    public function test_shared_fixture(array $c): void
    {
        $in = ['lines' => $c['lines'], 'order_discount' => $c['order_discount'] ?? null, 'delivery_charge' => $c['delivery_charge'] ?? 0];
        if (! empty($c['error'])) {
            $this->expectException(InvalidArgumentException::class);
            SaleTotalsCalculator::compute($in, $c['tax']);

            return;
        }
        $r = SaleTotalsCalculator::compute($in, $c['tax']);
        $e = $c['expect'];
        foreach (['subtotal', 'discount_total', 'tax_total', 'delivery_charge', 'grand_total'] as $k) {
            $this->assertSame($e[$k], $r[$k], $k);
        }
        foreach ($e['lines'] as $i => $l) {
            foreach ($l as $k => $v) {
                $this->assertSame($v, $r['lines'][$i][$k], "line $i $k");
            }
        }
    }

    private function randomCase(bool $uniform = false): array
    {
        $rate = mt_rand(0, 3) * 5;
        $lines = [];
        for ($i = 0, $n = mt_rand(1, 5); $i < $n; $i++) {
            $l = ['unit_price' => mt_rand(1, 5000) / 100, 'qty' => mt_rand(1, 9)];
            if (! $uniform) {
                if (mt_rand(0, 2) === 0) {
                    $l['discount'] = mt_rand(0, 1) ? ['type' => 'percent', 'value' => mt_rand(0, 1000) / 10] : ['type' => 'fixed', 'value' => mt_rand(0, 3000) / 100];
                }
                if (mt_rand(0, 3) === 0) {
                    $l['tax_rate'] = mt_rand(0, 3) * 5;
                }
            }
            $lines[] = $l;
        }
        $in = ['lines' => $lines, 'delivery_charge' => mt_rand(0, 100)];
        if (! $uniform && mt_rand(0, 1)) {
            $in['order_discount'] = mt_rand(0, 1) ? ['type' => 'percent', 'value' => mt_rand(0, 500) / 10] : ['type' => 'fixed', 'value' => mt_rand(0, 5000) / 100];
        }

        return [$in, ['rate' => $rate, 'inclusive' => (bool) mt_rand(0, 1)]];
    }

    public function test_property_grand_total_reconciles(): void
    {
        mt_srand(44);
        for ($i = 0; $i < 500; $i++) {
            [$in, $tax] = $this->randomCase();
            $r = SaleTotalsCalculator::compute($in, $tax);
            $sum = array_sum(array_map(fn ($l) => (float) $l['total'], $r['lines']));
            $this->assertEqualsWithDelta($sum + (float) $r['delivery_charge'], (float) $r['grand_total'], 0.001);
            // grand = subtotal - all discounts (+ tax when exclusive) + delivery
            $exp = (float) $r['subtotal'] - (float) $r['discount_total'] + ($tax['inclusive'] ? 0 : (float) $r['tax_total']) + (float) $r['delivery_charge'];
            $this->assertEqualsWithDelta($exp, (float) $r['grand_total'], 0.001, "case $i");
            foreach ($r['lines'] as $l) {
                $this->assertEqualsWithDelta((float) $l['net'] + (float) $l['tax'], (float) $l['total'], 0.001);
                $this->assertGreaterThanOrEqual(0, (float) $l['total']);
            }
        }
    }

    public function test_property_inclusive_equals_exclusive_when_inverse_converted(): void
    {
        mt_srand(45);
        for ($i = 0; $i < 300; $i++) {
            [$in, $tax] = $this->randomCase(true);
            // whole-taka prices keep price*(100+r)/100 exact in paisa
            foreach ($in['lines'] as &$l) {
                $l['unit_price'] = (float) mt_rand(1, 500);
            }
            unset($l);
            $inc = $in;
            foreach ($inc['lines'] as &$l) {
                $l['unit_price'] = $l['unit_price'] * (100 + $tax['rate']) / 100;
            }
            unset($l);
            $a = SaleTotalsCalculator::compute($in, ['rate' => $tax['rate'], 'inclusive' => false]);
            $b = SaleTotalsCalculator::compute($inc, ['rate' => $tax['rate'], 'inclusive' => true]);
            $this->assertSame($a['grand_total'], $b['grand_total'], "case $i");
            $this->assertSame($a['tax_total'], $b['tax_total'], "case $i");
        }
    }
}
