<?php

namespace App\Services\Reports\Courier;

use App\Models\Shipment;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** How each courier performs on shipments booked in the period: delivered / returned rates, COD at stake and shipping cost. */
class CourierPerformance extends ReportQuery
{
    public static function key(): string
    {
        return 'courier.performance';
    }

    public function title(): string
    {
        return 'Courier performance';
    }

    public function group(): string
    {
        return 'courier';
    }

    public function columns(): array
    {
        return [
            ['key' => 'courier', 'label' => 'Courier', 'type' => 'text'],
            ['key' => 'shipments', 'label' => 'Shipments', 'type' => 'number', 'sum' => true],
            ['key' => 'delivered', 'label' => 'Delivered', 'type' => 'number', 'sum' => true],
            ['key' => 'returned', 'label' => 'Returned', 'type' => 'number', 'sum' => true],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'type' => 'number', 'sum' => true],
            ['key' => 'open', 'label' => 'In progress', 'type' => 'number', 'sum' => true],
            ['key' => 'delivery_rate', 'label' => 'Delivery rate', 'type' => 'percent'],
            ['key' => 'return_rate', 'label' => 'Return rate', 'type' => 'percent'],
            ['key' => 'cod', 'label' => 'COD booked', 'type' => 'money', 'sum' => true],
            ['key' => 'cod_delivered', 'label' => 'COD delivered', 'type' => 'money', 'sum' => true],
            ['key' => 'cost', 'label' => 'Shipping cost', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        return Shipment::query()->join('couriers', 'couriers.id', '=', 'shipments.courier_id')
            ->whereBetween(\DB::raw('COALESCE(shipments.booked_at, shipments.created_at)'), $this->bounds($f))
            ->selectRaw("MAX(couriers.name) as courier, COUNT(*) as shipments,
                SUM(CASE WHEN shipments.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN shipments.status = 'returned' THEN 1 ELSE 0 END) as returned,
                SUM(CASE WHEN shipments.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(shipments.cod_amount) as cod, SUM(CASE WHEN shipments.status = 'delivered' THEN shipments.cod_amount ELSE 0 END) as cod_delivered, SUM(COALESCE(shipments.cost, 0)) as cost")
            ->groupBy('shipments.courier_id')->orderByDesc('shipments')->get()
            ->map(function ($r) {
                $done = (int) $r->delivered + (int) $r->returned;

                return [
                    'courier' => $r->courier, 'shipments' => (int) $r->shipments, 'delivered' => (int) $r->delivered, 'returned' => (int) $r->returned, 'cancelled' => (int) $r->cancelled,
                    'open' => (int) $r->shipments - (int) $r->delivered - (int) $r->returned - (int) $r->cancelled,
                    'delivery_rate' => $done ? round($r->delivered / $done * 100, 1) : 0, 'return_rate' => $done ? round($r->returned / $done * 100, 1) : 0,
                    'cod' => round((float) $r->cod, 2), 'cod_delivered' => round((float) $r->cod_delivered, 2), 'cost' => round((float) $r->cost, 2),
                ];
            });
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);
        if (! $t) {
            return null;
        }
        $done = $t['delivered'] + $t['returned'];

        return $t + ['delivery_rate' => $done ? round($t['delivered'] / $done * 100, 1) : 0, 'return_rate' => $done ? round($t['returned'] / $done * 100, 1) : 0];
    }
}
