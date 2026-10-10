<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

class ErpBackup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'erp:backup {--skip-dump : Skip the mysqldump step and only export CSVs}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dump the database and export key tables as CSV into storage/app/migration-backups/<timestamp>.';

    /**
     * Tables exported as CSV.
     */
    private const TABLES = [
        'products',
        'product_variants',
        'purchase_imports',
        'purchase_import_items',
        'invoices',
        'customers',
    ];

    public function handle(): int
    {
        $folder = rtrim(config('erp.backup_path'), '/\\').DIRECTORY_SEPARATOR.now()->format('Ymd-His');
        File::ensureDirectoryExists($folder);

        if (! $this->option('skip-dump') && ! $this->dump($folder.DIRECTORY_SEPARATOR.'db.sql')) {
            return self::FAILURE;
        }

        $this->info("Backup folder: {$folder}");

        foreach (self::TABLES as $table) {
            $count = $this->exportCsv($table, $folder.DIRECTORY_SEPARATOR."{$table}.csv");
            $this->line("{$table}: {$count}");
        }

        return self::SUCCESS;
    }

    private function dump(string $file): bool
    {
        $connection = config('database.connections.'.config('database.default'));

        $command = [
            config('erp.mysqldump'),
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            '--single-transaction',
            '--routines',
            '--result-file='.$file,
            $connection['database'],
        ];

        // Password goes through the environment, never argv.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) ($connection['password'] ?? '')]);
        $process->setTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('mysqldump failed: '.trim($process->getErrorOutput()));

            return false;
        }

        $this->info('Database dump written to '.$file);

        return true;
    }

    private function exportCsv(string $table, string $path): int
    {
        $handle = fopen($path, 'w');
        $count = 0;
        $headerWritten = false;

        DB::table($table)->orderBy('id')->chunk(500, function ($rows) use ($handle, &$count, &$headerWritten) {
            foreach ($rows as $row) {
                $row = (array) $row;

                if (! $headerWritten) {
                    fputcsv($handle, array_keys($row));
                    $headerWritten = true;
                }

                fputcsv($handle, array_values($row));
                $count++;
            }
        });

        if (! $headerWritten) {
            fputcsv($handle, Schema::getColumnListing($table));
        }

        fclose($handle);

        return $count;
    }
}
