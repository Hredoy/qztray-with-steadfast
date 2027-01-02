<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignSend;
use App\Models\PushToken;
use App\Models\WebOrder;
use App\Notifications\Notice;
use App\Services\Push\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/** Devices, switches and the bell list, for shoppers (website and app) and staff (admin web and app). */
class NotificationController extends Controller
{
    private const TOKEN = ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_:.\-]{20,512}$/'];

    // Shoppers. The device's own token is a guest's only key to it.

    public function device(Request $request)
    {
        $data = $request->validate([
            'token' => self::TOKEN,
            'platform' => ['required', 'in:android,web'],
            'locale' => ['required', 'in:en,bn'],
            'order_tokens' => ['array', 'max:20'],
            'order_tokens.*' => ['string', 'max:64'],
        ]);
        $account = Auth::guard('customer')->user();
        $device = PushToken::firstOrNew(['token' => $data['token']]);
        // Only a sign-out or the account itself changes a linked device: knowing its token is not enough.
        $locked = ! $account && $device->customer_account_id;
        // A staff browser or phone stays a staff one.
        if (! $device->user_id) {
            if (! $locked) {
                $device->fill([
                    'platform' => $data['platform'], 'locale' => $data['locale'], 'customer_account_id' => $account?->id,
                    'customer_token_id' => $request->attributes->get('customer_token')?->id,
                ])->save();
            }
            $this->link($device, $data['order_tokens'] ?? [], $account?->id);
            $this->remember($request, $device);
        }

        return response()->json(['channels' => $locked ? [] : $this->switches(Notify::SHOPPER_CHANNELS, $account ? $account->notify_prefs : $device->notify_prefs)]);
    }

    /** An order link proves the device may hear about that order. */
    private function link(PushToken $device, array $orderTokens, ?int $accountId): void
    {
        if (! $orderTokens) {
            return;
        }
        $orders = WebOrder::whereIn('token_hash', array_map(fn ($t) => hash('sha256', $t), $orderTokens))->get()->keyBy('id');
        foreach ($device->orders()->syncWithoutDetaching($orders->keys())['attached'] as $id) {
            $order = $orders[$id];
            // A guest turns notifications on just after ordering: say the order arrived. Signed-in owners heard already.
            if ($order->status === 'pending' && $order->created_at->gt(now()->subMinutes(30)) && (! $accountId || $order->account_id !== $accountId)) {
                rescue(fn () => $device->notify(new Notice('order_received', ['number' => $order->number], Notify::orderData($order))));
            }
        }
    }

    /** Reads the switches, or saves the ones sent: on the account when signed in, else on the device. */
    public function settings(Request $request)
    {
        $account = Auth::guard('customer')->user();
        $request->validate(['token' => $account ? ['nullable', 'string', 'max:512'] : self::TOKEN]);
        $owner = $account ?? PushToken::whereNull('user_id')->whereNull('customer_account_id')->where('token', $request->input('token'))->firstOrFail();

        return response()->json(['channels' => $this->save($request, $owner, Notify::SHOPPER_CHANNELS)]);
    }

    public function shopperFeed()
    {
        return response()->json($this->feed(Auth::guard('customer')->user()));
    }

    public function shopperRead(Request $request)
    {
        Auth::guard('customer')->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() || $request->is('api/*') ? response()->json(['message' => 'Saved.']) : back();
    }

    public function shopperPage()
    {
        $account = Auth::guard('customer')->user();

        return Inertia::render('shop/Notifications', $this->feed($account) + ['channels' => $this->switches(Notify::SHOPPER_CHANNELS, $account->notify_prefs)]);
    }

    /** The app reports a campaign it was opened from. */
    public function opened(Request $request)
    {
        $data = $request->validate(['token' => self::TOKEN, 'campaign' => ['required', 'integer']]);
        $device = PushToken::where('token', $data['token'])->first();
        $device && CampaignSend::where('campaign_id', $data['campaign'])->where('push_token_id', $device->id)->whereNull('opened_at')->update(['opened_at' => now()]);

        return response()->json(['message' => 'Saved.']);
    }

    /** A browser's tap: signed link, counted once, then on to where the campaign points. */
    public function open(CampaignSend $send)
    {
        $send->opened_at || $send->update(['opened_at' => now()]);

        return redirect(Campaign::findOrFail($send->campaign_id)->link);
    }

    // Staff.

    public function registerStaff(Request $request)
    {
        $data = $request->validate(['token' => self::TOKEN]);
        $apiToken = $request->attributes->get('apiToken');
        $device = PushToken::updateOrCreate(['token' => $data['token']], [
            'user_id' => $request->user()->id, 'api_token_id' => $apiToken?->id, 'customer_account_id' => null,
            'platform' => $apiToken ? 'android' : 'web', 'locale' => 'en', 'notify_prefs' => null,
        ]);
        $device->orders()->detach();
        $device->touch();
        $this->remember($request, $device);

        return response()->json(['message' => 'Saved.']);
    }

    public function staffFeed(Request $request)
    {
        return response()->json($this->feed($request->user()));
    }

    public function staffRead(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() || $request->is('api/*') ? response()->json(['message' => 'Saved.']) : back();
    }

    public function staffSettings(Request $request)
    {
        return response()->json(['channels' => $this->save($request, $request->user(), Notify::STAFF_CHANNELS)]);
    }

    public function staffPage(Request $request)
    {
        return Inertia::render('notifications/Index', $this->feed($request->user()) + ['channels' => $this->switches(Notify::STAFF_CHANNELS, $request->user()->notify_prefs)]);
    }

    /** What the sign-out listener reads. The app has no cookies and is unlinked by its own token. */
    private function remember(Request $request, PushToken $device): void
    {
        $request->hasSession() && cookie()->queue(cookie()->forever('push_token', $device->token));
    }

    private function feed($notifiable): array
    {
        return [
            'unread' => $notifiable->unreadNotifications()->count(),
            'items' => $notifiable->notifications()->limit(50)->get()->map(function ($n) {
                [$title, $body] = Notice::render($n->data['type'], $n->data['params'] ?? [], app()->getLocale());

                return ['id' => $n->id, 'title' => $title, 'body' => $body, 'url' => $n->data['data']['url'] ?? null,
                    'data' => (object) ($n->data['data'] ?? []), 'read' => (bool) $n->read_at, 'created_at' => $n->created_at->toIso8601String()];
            })->all(),
        ];
    }

    private function save(Request $request, $owner, array $channels): array
    {
        $data = $request->validate(['channels' => ['array:'.implode(',', array_keys($channels))], 'channels.*' => ['boolean']]);
        if (! empty($data['channels'])) {
            $owner->forceFill(['notify_prefs' => array_map('boolval', $data['channels']) + ($owner->notify_prefs ?? [])])->save();
        }

        return $this->switches($channels, $owner->notify_prefs);
    }

    private function switches(array $channels, ?array $prefs): array
    {
        return array_map(fn ($key) => ['key' => $key, 'label' => __($channels[$key]), 'on' => Notify::on($prefs, $key)], array_keys($channels));
    }
}
