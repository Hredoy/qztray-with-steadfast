<?php

namespace App\Console\Commands;

use App\Services\Purchasing\PurchaseLineCleanupService;
use Illuminate\Console\Command;

class ErpFixPurchaseLines extends Command
{
    protected $signature = 'erp:fix-purchase-lines {--dry-run : Preview only (default)} {--apply : Write the changes} {--link=* : ITEM_ID:VARIANT_ID to link a real product line} {--csv= : Write the before/after preview CSV to this path}';

    protected $description = 'Convert unlinked delivery/shipping/carton purchase lines into purchase_costs and link real product lines. Totals/payments untouched.';

    public function handle(PurchaseLineCleanupService $svc): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Choose --dry-run or --apply, not both.');

            return self::INVALID;
        }

        $links = [];
        foreach ((array) $this->option('link') as $pair) {
            if (! preg_match('/^(\d+):(\d+)$/', $pair, $m)) {
                $this->error("Bad --link '{$pair}', expected ITEM_ID:VARIANT_ID.");

                return self::INVALID;
            }
            $links[(int) $m[1]] = (int) $m[2];
        }

        $apply = (bool) $this->option('apply');
        try {
            $rows = $svc->run($apply, $links);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($path = $this->option('csv')) {
            file_put_contents($path, $svc->csv($rows));
            $this->info("Preview CSV written to {$path}");
        }
        $this->table(PurchaseLineCleanupService::COLUMNS, array_map(fn ($r) => array_values($r), $rows));
        $this->info(($apply ? 'Applied' : '[dry-run] Would apply').': '.count($rows).' row(s).');

        return self::SUCCESS;
    }
}
