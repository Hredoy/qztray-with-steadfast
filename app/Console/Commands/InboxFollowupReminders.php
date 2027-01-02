<?php

namespace App\Console\Commands;

use App\Models\InboxConversation;
use App\Services\Push\Notify;
use Illuminate\Console\Command;

class InboxFollowupReminders extends Command
{
    protected $signature = 'inbox:followup-reminders';

    protected $description = 'Push staff devices a count of inbox follow-ups due today or overdue (never messages a customer)';

    public function handle(): int
    {
        $due = InboxConversation::whereDate('followup_at', '<=', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString())->count();
        // Count only, no names or numbers: the text shows on lock screens.
        $due && Notify::staff('followups', ['count' => $due], ['url' => '/inbox']);

        return self::SUCCESS;
    }
}
