<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Day 82: drops the pre-v3 tables once the owner is sure nothing needs them. It is deliberately NOT part of a migration:
 * run it after at least one clean release, and it refuses unless the data has demonstrably moved on.
 *   wholesale_orders  must be empty (the feature was retired with zero rows)
 *   order_notes       every row must have been migrated into sale_quotations (erp:migrate-order-notes)
 * Default is a report; --apply writes a copy of each table to storage/app/legacy-archive first, then drops it.
 */
class RetireLegacy extends Command
{
    protected $signature = 'erp:retire-legacy {--apply : Archive and drop the tables that pass their checks} {--i-have-a-backup : Required with --apply}';

    protected $description = 'Report (default) or drop the retired order_notes / wholesale_orders tables, after checks.';

    public function handle(): int
    {
        $checks = [
            'wholesale_orders' => fn () => [DB::table('wholesale_orders')->count() === 0, 'has '.DB::table('wholesale_orders')->count().' row(s); it must be empty'],
            'order_notes' => fn () => $this->orderNotesMigrated(),
        ];
        $rows = [];
        $ok = [];
        foreach ($checks as $table => $check) {
            if (! Schema::hasTable($table)) {
                $rows[] = [$table, '—', 'already gone'];

                continue;
            }
            [$pass, $why] = $check();
            $rows[] = [$table, DB::table($table)->count(), $pass ? 'safe to retire' : 'KEEP: '.$why];
            $pass && $ok[] = $table;
        }
        $this->table(['Table', 'Rows', 'Verdict'], $rows);

        if (! $this->option('apply')) {
            $this->line('Report only. Re-run with --apply --i-have-a-backup to archive and drop the safe ones.');

            return self::SUCCESS;
        }
        if (! $this->option('i-have-a-backup')) {
            $this->error('Refusing: pass --i-have-a-backup to confirm a database backup exists (php artisan erp:backup).');

            return self::FAILURE;
        }
        foreach ($ok as $table) {
            $dir = storage_path('app/legacy-archive');
            @mkdir($dir, 0775, true);
            file_put_contents("{$dir}/{$table}-".now()->format('Ymd-His').'.json', json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            Schema::drop($table);
            $this->info("Archived and dropped {$table}.");
        }

        return self::SUCCESS;
    }

    /** @return array{0: bool, 1: string} */
    private function orderNotesMigrated(): array
    {
        $total = DB::table('order_notes')->count();
        $linked = Schema::hasColumn('sale_quotations', 'order_note_id') ? DB::table('sale_quotations')->whereNotNull('order_note_id')->distinct()->count('order_note_id') : 0;

        return [$total === $linked, "{$linked} of {$total} migrated to sale quotations (run erp:migrate-order-notes --apply)"];
    }
}
