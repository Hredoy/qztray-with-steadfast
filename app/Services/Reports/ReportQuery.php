<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Day 73: base of every report. A report declares its columns and filters and returns plain rows; ReportQuery
 * normalises the date range, computes the totals row, and feeds both the on-screen table and the CSV / PDF exports,
 * so a figure can never differ between the screen and a download.
 *
 * Column types: text, date, number, money, percent. A column with 'sum' => true is totalled.
 */
abstract class ReportQuery
{
    /** Stable id used in URLs and translation keys, e.g. "sales.by_day". */
    abstract public static function key(): string;

    /** English title (exports use it; the screen translates reports.<key>.title). */
    abstract public function title(): string;

    /** @return list<array{key:string,label:string,type:string,sum?:bool}> */
    abstract public function columns(): array;

    /** @param  array{from:string,to:string,q:?string}  $f normalised filters  @return Collection<int, array<string, mixed>> */
    abstract protected function rows(array $f): Collection;

    /** Report group shown on the catalogue page. */
    public function group(): string
    {
        return explode('.', static::key())[0];
    }

    /** Permission needed to open it. */
    public function permission(): string
    {
        return 'reports.view';
    }

    /** Filters this report understands beyond the date range. @return list<array{name:string,type:string,options?:list<string>}> */
    public function filters(): array
    {
        return [];
    }

    /** Whether the date range applies (point-in-time reports such as stock valuation say no). */
    public function usesDates(): bool
    {
        return true;
    }

    /** @return array{key:string,title:string,columns:array,filters:array,applied:array,rows:list<array>,totals:?array} */
    public function run(array $input = []): array
    {
        $f = $this->normalise($input);
        $rows = $this->rows($f)->values();

        return [
            'key' => static::key(), 'title' => $this->title(), 'columns' => $this->columns(), 'filters' => $this->filters(),
            'uses_dates' => $this->usesDates(), 'applied' => $f, 'rows' => $rows->all(), 'totals' => $this->totals($rows),
        ];
    }

    /** CSV text with a UTF-8 BOM so Excel opens Bengali and ৳ correctly. */
    public function csv(array $input = []): string
    {
        $r = $this->run($input);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_column($r['columns'], 'label'));
        foreach ($r['rows'] as $row) {
            fputcsv($out, array_map(fn ($c) => $this->plain($row[$c['key']] ?? '', $c['type']), $r['columns']));
        }
        if ($r['totals']) {
            fputcsv($out, array_map(fn ($c, $i) => $i === 0 ? 'Total' : $this->plain($r['totals'][$c['key']] ?? '', $c['type']), $r['columns'], array_keys($r['columns'])));
        }
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }

    /** Date range plus the declared extra filters, with sensible defaults (this month). */
    public function normalise(array $in): array
    {
        $today = CarbonImmutable::today();
        $from = $this->date($in['from'] ?? null) ?? $today->startOfMonth();
        $to = $this->date($in['to'] ?? null) ?? $today;
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $f = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'q' => isset($in['q']) && trim((string) $in['q']) !== '' ? trim((string) $in['q']) : null];
        foreach ($this->filters() as $spec) {
            $f[$spec['name']] = $in[$spec['name']] ?? null;
            if ($f[$spec['name']] === '') {
                $f[$spec['name']] = null;
            }
        }

        return $f;
    }

    protected function totals(Collection $rows): ?array
    {
        $sums = array_filter($this->columns(), fn ($c) => ! empty($c['sum']));
        if (! $sums || $rows->isEmpty()) {
            return null;
        }
        $t = [];
        foreach ($sums as $c) {
            $t[$c['key']] = round((float) $rows->sum(fn ($r) => (float) ($r[$c['key']] ?? 0)), 2);
        }

        return $t;
    }

    /** start-of-day / end-of-day bounds for created_at style columns. @return array{0:string,1:string} */
    protected function bounds(array $f): array
    {
        return [$f['from'].' 00:00:00', $f['to'].' 23:59:59'];
    }

    /** SQL for the calendar day of a datetime column, portable across SQLite (tests) and MySQL. */
    protected function dayExpr(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m-%d', {$column})" : "DATE({$column})";
    }

    private function date(mixed $v): ?CarbonImmutable
    {
        try {
            return $v ? CarbonImmutable::parse((string) $v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function plain(mixed $v, string $type): string
    {
        return match ($type) {
            'money', 'number', 'percent' => $v === '' || $v === null ? '' : (string) round((float) $v, 2),
            default => (string) $v,
        };
    }
}
