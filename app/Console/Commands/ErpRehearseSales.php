<?php

namespace App\Console\Commands;

use App\Services\Sales\SalesRehearsal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ErpRehearseSales extends Command
{
    protected $signature = 'erp:rehearse-sales {--i-know-this-is-a-copy : Required when APP_ENV=production}';

    protected $description = 'Runs the sales/stock scenarios (enforce ON) inside a transaction that is ALWAYS rolled back, then prints PASS/FAIL per step.';

    public function handle(SalesRehearsal $rehearsal): int
    {
        if (app()->environment('production') && ! $this->option('i-know-this-is-a-copy')) {
            $this->error('Refusing to run in production without --i-know-this-is-a-copy.');

            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            $rows = $rehearsal->run();
        } finally {
            DB::rollBack(); // nothing the rehearsal wrote survives
        }

        $this->table(['Scenario', 'Result', 'Detail'], array_map(fn ($r) => [$r['scenario'], $r['ok'] ? 'PASS' : 'FAIL', $r['detail']], $rows));
        $failed = count(array_filter($rows, fn ($r) => ! $r['ok']));
        $failed ? $this->error("{$failed} scenario(s) failed.") : $this->info('All scenarios passed (changes rolled back).');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
