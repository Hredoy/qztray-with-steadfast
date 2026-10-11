<?php

namespace App\Console\Commands;

use App\Services\Reports\DailySummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class BuildDailySummaries extends Command
{
    protected $signature = 'erp:build-summaries {--days=2 : Rebuild today and this many days back} {--from= : Start date (YYYY-MM-DD)} {--to= : End date (default today)} {--all : Everything from the first recorded day}';

    protected $description = 'Rebuild daily_summaries (idempotent). Runs nightly for the last two days; use --all after importing history.';

    public function handle(DailySummaryService $svc): int
    {
        $to = $this->option('to') ? CarbonImmutable::parse($this->option('to')) : CarbonImmutable::today();
        if ($this->option('all')) {
            $from = $svc->earliestDay();
            if (! $from) {
                $this->info('Nothing to summarise yet.');

                return self::SUCCESS;
            }
        } elseif ($this->option('from')) {
            $from = CarbonImmutable::parse($this->option('from'));
        } else {
            $from = $to->subDays(max(0, (int) $this->option('days')));
        }

        $this->info('Rebuilt '.$svc->rebuildRange($from, $to).' day(s): '.$from->toDateString().' to '.$to->toDateString().'.');

        return self::SUCCESS;
    }
}
