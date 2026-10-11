<?php

namespace App\Services\Reports;

use App\Services\Reports\Sales\SalesByCustomer;
use App\Services\Reports\Sales\SalesByDay;
use App\Services\Reports\Sales\SalesByProduct;

/** Day 73: the catalogue. Add a report by adding its class here; the page, exports and permissions follow. */
class ReportRegistry
{
    /** @var list<class-string<ReportQuery>> */
    private const REPORTS = [
        SalesByDay::class,
        SalesByProduct::class,
        SalesByCustomer::class,
    ];

    /** @return array<string, ReportQuery> keyed by report key */
    public function all(): array
    {
        $out = [];
        foreach (self::REPORTS as $class) {
            $out[$class::key()] = app($class);
        }

        return $out;
    }

    public function find(string $key): ?ReportQuery
    {
        return $this->all()[$key] ?? null;
    }

    /** Groups in display order, each with the reports the user is allowed to open. */
    public function catalogue(?\App\Models\User $user): array
    {
        $groups = [];
        foreach ($this->all() as $key => $r) {
            if ($user && ! $user->can($r->permission())) {
                continue;
            }
            $groups[$r->group()][] = ['key' => $key, 'title' => $r->title(), 'permission' => $r->permission()];
        }

        return $groups;
    }
}
