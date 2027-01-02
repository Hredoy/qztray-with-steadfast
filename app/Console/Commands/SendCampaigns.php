<?php

namespace App\Console\Commands;

use App\Services\Push\Campaigns;
use Illuminate\Console\Command;

class SendCampaigns extends Command
{
    protected $signature = 'campaigns:send';

    protected $description = 'Send offer campaigns that are due, outside quiet hours';

    public function handle(Campaigns $campaigns): int
    {
        $campaigns->runDue();

        return self::SUCCESS;
    }
}
