<?php

namespace App\Services\Push;

use App\Models\BusinessSetting;
use App\Models\Campaign;
use App\Models\CampaignSend;
use App\Models\Customer;
use App\Models\PushToken;
use App\Services\Customers\CustomerSegments;
use App\Services\Shop\Checkout;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Marketing pushes to shoppers who turned "Offers and news" on. */
class Campaigns
{
    public const TIMEZONE = 'Asia/Dhaka';

    private const KEY = 'campaigns.limits';

    public function __construct(private Fcm $fcm) {}

    /** @return array{per_week: int, quiet_from: int, quiet_to: int} */
    public static function limits(): array
    {
        return (BusinessSetting::firstWhere('key', self::KEY)?->value ?? []) + ['per_week' => 2, 'quiet_from' => 21, 'quiet_to' => 9];
    }

    public static function saveLimits(array $limits): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => $limits]);
    }

    public static function quiet(): bool
    {
        ['quiet_from' => $from, 'quiet_to' => $to] = self::limits();
        $hour = now(self::TIMEZONE)->hour;

        // The window usually wraps past midnight.
        return $from > $to ? $hour >= $from || $hour < $to : $hour >= $from && $hour < $to;
    }

    /** @return Collection<int, PushToken> opted-in shopper devices the campaign is meant for */
    public function audience(Campaign $campaign): Collection
    {
        $devices = PushToken::with('account')->whereNull('user_id')->get()->filter->wantsPush('offers');
        $devices = $devices->reject(fn (PushToken $d) => $d->account && ! $d->account->active);

        if ($campaign->audience === 'everyone') {
            return $devices->values();
        }
        $devices = $devices->filter->account;
        if ($campaign->audience !== 'accounts') {
            $customers = Customer::query();
            $campaign->audience === 'group'
                ? $customers->where('customer_group_id', (int) $campaign->audience_value)
                : app(CustomerSegments::class)->scope($customers, (string) $campaign->audience_value);
            $keys = $customers->pluck('phone')->map(fn ($p) => Checkout::phoneKey((string) $p))->flip();
            $devices = $devices->filter(fn (PushToken $d) => $keys->has($d->account->phone_key));
        }

        return $devices->values();
    }

    /** Sends one due campaign. shortcut: one device at a time in the scheduler; queue it once audiences reach thousands. */
    public function send(Campaign $campaign): void
    {
        $row = Campaign::whereKey($campaign->id);
        // Claimed first, so an overlapping run cannot send it again. One stuck "sending" was cut off and is taken over.
        if (! (clone $row)->where(fn ($q) => $q->where('status', 'scheduled')->orWhere(fn ($w) => $this->stuck($w)))
            ->update(['status' => 'sending', 'updated_at' => now()])) {
            return;
        }
        $cap = self::limits()['per_week'];
        $done = $campaign->sends()->pluck('push_token_id')->flip();
        foreach ($this->audience($campaign)->reject(fn (PushToken $d) => $done->has($d->id)) as $device) {
            // Night fell mid-send: the rest go in the morning.
            if (self::quiet()) {
                (clone $row)->update(['status' => 'scheduled']);

                return;
            }
            // One bad device must not strand everyone after it.
            rescue(function () use ($campaign, $device, $cap) {
                $person = $device->customer_account_id ? "a{$device->customer_account_id}" : "t{$device->id}";
                // By device too: signing out must not reset the count.
                $recent = CampaignSend::where(fn ($q) => $q->where('person', $person)->orWhere('push_token_id', $device->id))
                    ->where('campaign_id', '!=', $campaign->id)
                    ->where('ok', true)->where('created_at', '>', now()->subWeek())->distinct()->count('campaign_id');
                if ($recent < $cap) {
                    $send = $campaign->sends()->create(['push_token_id' => $device->id, 'person' => $person]);
                    $send->update(['ok' => $this->push($campaign, $device, $send->id)]);
                }
            });
            (clone $row)->update(['updated_at' => now()]);
        }
        $allFailed = $campaign->sends()->exists() && ! $campaign->sends()->where('ok', true)->exists();
        (clone $row)->update(['status' => $allFailed ? 'failed' : 'sent']);
    }

    private function stuck($query): void
    {
        $query->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15));
    }

    /** Seconds an offer may wait for an offline phone: four hours, and never into the quiet hours. */
    private function ttl(): int
    {
        $start = now(self::TIMEZONE)->setTime(self::limits()['quiet_from'], 0);
        $start = $start->isPast() ? $start->addDay() : $start;

        return max(60, min(14400, (int) now()->diffInSeconds($start)));
    }

    /** Also used for "send to my phone", without a send record. */
    public function push(Campaign $campaign, PushToken $device, ?int $sendId = null): bool
    {
        $bn = $device->locale === 'bn';
        // A browser cannot report the tap itself, so its link passes through us once.
        $url = $sendId && $device->platform === 'web'
            ? URL::signedRoute('push.open', ['send' => $sendId], absolute: false)
            : $campaign->link;
        $image = $campaign->image ? url(Storage::disk('public')->url($campaign->image)) : null;

        return $this->fcm->send(
            $device,
            ($bn ? $campaign->title_bn : null) ?: $campaign->title_en,
            ($bn ? $campaign->body_bn : null) ?: $campaign->body_en,
            ['url' => $url] + ($sendId ? ['campaign' => $campaign->id] : []),
            'offers',
            $image,
            $this->ttl(),
        );
    }

    /** What the scheduler runs. */
    public function runDue(): void
    {
        // A campaign that could not go out for a day is stale news.
        Campaign::where('status', 'scheduled')->where('scheduled_at', '<', now()->subDay())->whereDoesntHave('sends')->update(['status' => 'missed']);
        if (! $this->fcm->configured() || self::quiet()) {
            return;
        }
        Campaign::where(fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orWhere(fn ($w) => $this->stuck($w)))
            ->orderBy('scheduled_at')->get()->each(fn ($c) => $this->send($c));
    }
}
