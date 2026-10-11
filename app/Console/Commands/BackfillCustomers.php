<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\Customers\CustomerMerge;
use App\Services\Customers\CustomerStats;
use Illuminate\Console\Command;

class BackfillCustomers extends Command
{
    protected $signature = 'erp:backfill-customers {--dry-run : Report only} {--apply : Write codes, phone keys and cached stats}';

    protected $description = 'Give existing customers a code and a phone key, rebuild their cached order stats, and report duplicate phone numbers (merging is a manual decision). Idempotent.';

    public function handle(CustomerStats $stats, CustomerMerge $merge): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pass exactly one of --dry-run or --apply.');

            return self::INVALID;
        }
        $apply = $this->option('apply');
        $codes = $keys = $total = 0;

        Customer::orderBy('id')->each(function (Customer $c) use ($apply, $stats, &$codes, &$keys, &$total) {
            $total++;
            $fill = [];
            if (! $c->code) {
                $fill['code'] = sprintf('CUS-%06d', $c->id);
                $codes++;
            }
            if ($c->phone_key !== Customer::phoneKey($c->phone)) {
                $fill['phone_key'] = Customer::phoneKey($c->phone);
                $keys++;
            }
            if ($apply) {
                $fill && $c->forceFill($fill)->saveQuietly();
                $stats->refresh($c);
            }
        });

        $dups = $merge->duplicates();
        $this->info(sprintf('%s: %d customers, %d codes to assign, %d phone keys to set, stats %s.', $apply ? 'Applied' : 'Dry run', $total, $codes, $keys, $apply ? 'rebuilt' : 'would be rebuilt'));
        if ($apply) {
            // Duplicates are only worth reporting once the keys are written.
            $this->line($dups->count().' phone number(s) are shared by more than one customer'.($dups->count() ? ' (Customers > Duplicates).' : '.'));
        }

        return self::SUCCESS;
    }
}
