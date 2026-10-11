<?php

namespace App\Services\Finance;

use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Common\Entity\Row;

/** Three-sheet XLSX <-> OpeningBalanceService payload. */
class OpeningBalanceExcel
{
    public const SHEETS = [
        'Accounts' => ['accounts', ['name', 'type', 'opening_balance']],
        'Capital' => ['capital', ['account', 'type', 'amount', 'date', 'investor', 'notes']],
        'SupplierPayments' => ['supplier_payments', ['supplier', 'account', 'amount', 'paid_at', 'method', 'notes']],
    ];

    public function template(string $path): void
    {
        $w = new Writer;
        $w->openToFile($path);
        $first = true;
        foreach (self::SHEETS as $name => [, $cols]) {
            $first ? $w->getCurrentSheet()->setName($name) : $w->addNewSheetAndMakeItCurrent()->setName($name);
            $first = false;
            $w->addRow(Row::fromValues($cols));
        }
        $w->close();
    }

    /** @return array{payload: array, errors: list<string>} errors here are structural (missing sheet/header). */
    public function parse(string $path): array
    {
        $payload = ['accounts' => [], 'capital' => [], 'supplier_payments' => []];
        $errors = [];
        $seen = [];
        $r = new Reader;
        $r->open($path);
        foreach ($r->getSheetIterator() as $sheet) {
            if (! isset(self::SHEETS[$sheet->getName()])) {
                continue;
            }
            [$key, $cols] = self::SHEETS[$sheet->getName()];
            $seen[] = $sheet->getName();
            $header = null;
            foreach ($sheet->getRowIterator() as $i => $row) {
                $vals = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : (is_string($c) ? trim($c) : $c), $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(trim((string) $h)), $vals);
                    if (array_diff($cols, $header)) {
                        $errors[] = "{$sheet->getName()}: header must contain ".implode(', ', $cols);
                        break;
                    }

                    continue;
                }
                if (! array_filter($vals, fn ($v) => $v !== null && $v !== '')) {
                    continue;
                }
                $assoc = ['_row' => $i];
                foreach ($header as $n => $h) {
                    $assoc[$h] = $vals[$n] ?? null;
                }
                $payload[$key][] = $assoc;
            }
        }
        $r->close();
        foreach (array_diff(array_keys(self::SHEETS), $seen) as $missing) {
            $errors[] = "Missing sheet {$missing}";
        }

        return compact('payload', 'errors');
    }
}
