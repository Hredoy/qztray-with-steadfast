<?php

namespace App\Console\Commands;

use App\Models\InboxConversation;
use App\Models\PushToken;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;

class InboxFollowupReminders extends Command
{
    protected $signature = 'inbox:followup-reminders';

    protected $description = 'Push staff devices a count of inbox follow-ups due today or overdue (never messages a customer)';

    public function handle(): int
    {
        $due = InboxConversation::whereDate('followup_at', '<=', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString())->count();
        if ($due === 0) {
            return self::SUCCESS;
        }

        // Count only, no names or numbers: the text shows on lock screens.
        $body = $due === 1 ? '1 follow-up due today' : "$due follow-ups due today";
        $devices = PushToken::with('user')->get()->filter(fn ($d) => $d->user->can('inbox.use'))->values();

        // Same Expo call as SendInboxPush; kept separate so that job stays untouched.
        foreach ($devices->chunk(100) as $chunk) {
            $chunk = $chunk->values();
            try {
                $results = Http::connectTimeout(5)->timeout(20)->post('https://exp.host/--/api/v2/push/send', $chunk->map(fn ($d) => [
                'to' => $d->token,
                'title' => 'Inbox follow-ups',
                'body' => $body,
                'sound' => 'default',
                'channelId' => 'default',
            ])->all())->throw()->json('data', []);
            } catch (HttpClientException) {
                // No retry: a repeated reminder is worse than a missed one. Message omits tokens and payload.
                $this->error('Expo push request failed.');

                return self::FAILURE;
            }

            foreach ($results as $i => $result) {
                if (($result['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    $chunk[$i]?->delete();
                }
            }
        }

        return self::SUCCESS;
    }
}
