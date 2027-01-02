<?php

namespace Tests\Feature\Notifications;

use App\Models\ApiToken;
use App\Models\Campaign;
use App\Models\CampaignSend;
use App\Models\CustomerAccount;
use App\Models\PushToken;
use App\Notifications\Notice;
use App\Services\Push\Campaigns;
use App\Services\Push\Fcm;
use App\Services\Push\Notify;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Shop\ApiTestCase;

/** Signing out, broken keys, interrupted sends: the ways a notification can reach the wrong phone or never leave. */
class NotificationSafetyTest extends ApiTestCase
{
    use FakesFirebase;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in Dhaka.
        $this->travelTo(Carbon::parse('2027-03-01 12:00', 'Asia/Dhaka')->utc());
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false]);
    }

    private function register(string $name, ?string $token = null): void
    {
        $this->api('POST', 'devices', ['token' => $this->fcmToken($name), 'platform' => 'android', 'locale' => 'en'], $token)->assertOk();
    }

    private function device(string $name): PushToken
    {
        return PushToken::where('token', $this->fcmToken($name))->firstOrFail();
    }

    private function opted(string $name, ?CustomerAccount $account = null): PushToken
    {
        return PushToken::create(['token' => $this->fcmToken($name), 'customer_account_id' => $account?->id, 'notify_prefs' => ['offers' => true]]);
    }

    private function campaign(array $over = []): Campaign
    {
        return Campaign::create($over + ['title_en' => 'Sale', 'body_en' => 'Ten off', 'audience' => 'everyone', 'scheduled_at' => now()]);
    }

    public function test_app_sign_out_unlinks_and_keeps_the_offers_opt_out(): void
    {
        $account = $this->account();
        $this->register('g');
        $this->device('g')->update(['notify_prefs' => ['offers' => true]]);
        $this->register('g', $token = $this->token($account));
        $this->api('POST', 'devices/settings', ['channels' => ['offers' => false]], $token)->assertOk();

        $this->api('POST', 'auth/logout', [], $token)->assertNoContent();

        $this->assertNull($this->device('g')->customer_account_id);
        $this->assertFalse($this->device('g')->wantsPush('offers'));
    }

    public function test_a_password_change_keeps_only_the_phone_that_made_it(): void
    {
        $account = $this->account();
        $this->register('mine', $mine = $this->token($account));
        $this->register('lost', $this->token($account));

        $this->api('PUT', 'me/password', ['current_password' => 'secret-pass-1', 'password' => 'another-Pass-22', 'password_confirmation' => 'another-Pass-22'], $mine)->assertNoContent();
        $this->assertSame($account->id, $this->device('mine')->customer_account_id);
        $this->assertNull($this->device('lost')->customer_account_id);

        // Staff resetting it signs every phone out.
        $this->actingAs($this->superAdmin())->post("/web-orders/accounts/{$account->id}/reset")->assertRedirect();
        $this->assertNull($this->device('mine')->customer_account_id);
    }

    public function test_website_sign_out_stops_a_browser_turned_on_in_an_earlier_session(): void
    {
        $account = $this->account();
        $login = ['phone' => $account->phone, 'password' => 'secret-pass-1'];
        $this->post('/account/login', $login)->assertRedirect();
        $cookie = $this->post('/push/device', ['token' => $this->fcmToken('web'), 'platform' => 'web', 'locale' => 'en'])->assertOk()->getCookie('push_token')->getValue();
        $this->assertSame($account->id, $this->device('web')->customer_account_id);

        // A new session: only the cookie remembers the browser.
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->post('/account/login', $login);
        $this->withCookie('push_token', $cookie)->post('/account/logout')->assertRedirect();

        $this->assertNull($this->device('web')->customer_account_id);
    }

    public function test_expired_staff_sign_ins_and_changed_passwords_get_nothing(): void
    {
        $this->firebase();
        $boss = $this->superAdmin();
        $token = fn (string $n, array $over) => ApiToken::create($over + ['user_id' => $boss->id, 'name' => 't', 'token_hash' => $n, 'last_used_at' => now()]);
        $phone = fn (string $n, ?int $id) => PushToken::create(['token' => $this->fcmToken($n), 'user_id' => $boss->id, 'api_token_id' => $id]);
        $phone('live', $token('a', [])->id);
        $phone('expired', $token('b', ['expires_at' => now()->subMinute()])->id);
        $phone('idle', $token('c', ['last_used_at' => now()->subDays(61)])->id);
        $phone('browser', null);
        $phone('oldbrowser', null)->forceFill(['updated_at' => now()->subDays(61)])->saveQuietly();

        Notify::staff('followups', ['count' => 1]);
        $this->assertSame([1, 0, 0, 1, 0], array_map(fn ($n) => count($this->told($n)), ['live', 'expired', 'idle', 'browser', 'oldbrowser']));

        $boss->update(['password' => 'a-brand-new-password']);
        $this->assertSame(0, PushToken::count());
    }

    public function test_only_a_bad_token_is_deleted_never_a_bad_key(): void
    {
        $this->firebase(Http::sequence()
            ->push(['error' => ['details' => [['errorCode' => 'SENDER_ID_MISMATCH']]]], 403)
            ->push(['error' => ['details' => [['errorCode' => 'INVALID_ARGUMENT'], ['fieldViolations' => [['field' => 'message.data']]]]]], 400)
            ->push(['error' => ['details' => [['errorCode' => 'INVALID_ARGUMENT'], ['fieldViolations' => [['field' => 'message.token']]]]]], 400));
        $device = $this->opted('x');
        $send = fn () => app(Fcm::class)->send($device, 't', 'b', [], 'offers');

        $send();
        $send();
        $this->assertSame(1, PushToken::count());
        $send();
        $this->assertSame(0, PushToken::count());
        Http::assertSent(fn ($r) => ($r['message']['android']['ttl'] ?? null) === '14400s');
    }

    public function test_one_failing_device_does_not_strand_a_campaign(): void
    {
        $this->opted('a');
        $second = $this->opted('b');
        $this->opted('c');
        // The second phone disappears while the first is being told.
        $this->firebase(function () use ($second) {
            PushToken::whereKey($second->id)->delete();

            return Http::response(['name' => 'ok']);
        });

        $campaign = $this->campaign();
        app(Campaigns::class)->runDue();
        $this->assertSame('sent', $campaign->refresh()->status);
        $this->assertCount(1, $this->told('c'));
    }

    public function test_a_cut_off_send_is_taken_over_without_repeating(): void
    {
        $this->firebase();
        $a = $this->opted('a');
        $this->opted('b');
        $campaign = $this->campaign(['status' => 'sending']);
        $campaign->sends()->create(['push_token_id' => $a->id, 'person' => "t{$a->id}", 'ok' => true]);

        app(Campaigns::class)->runDue();
        $this->assertSame([], $this->pushes(), 'still fresh, may be running');

        $this->travel(20)->minutes();
        app(Campaigns::class)->runDue();
        $this->assertSame([[], 1, 'sent'], [$this->told('a'), count($this->told('b')), $campaign->refresh()->status]);
    }

    public function test_quiet_hours_hold_in_the_middle_of_a_send(): void
    {
        $this->opted('a');
        $this->opted('b');
        $this->travelTo(Carbon::parse('2027-03-01 20:59', 'Asia/Dhaka')->utc());
        $this->firebase(function () {
            $this->travelTo(Carbon::parse('2027-03-01 21:01', 'Asia/Dhaka')->utc());

            return Http::response(['name' => 'ok']);
        });
        $campaign = $this->campaign();

        app(Campaigns::class)->runDue();
        $this->assertSame([1, 'scheduled'], [count($this->pushes()), $campaign->refresh()->status]);

        $this->travelTo(Carbon::parse('2027-03-02 09:05', 'Asia/Dhaka')->utc());
        app(Campaigns::class)->runDue();
        $this->assertSame([1, 1, 'sent'], [count($this->told('a')), count($this->told('b')), $campaign->refresh()->status]);
    }

    public function test_the_weekly_limit_survives_signing_out_and_all_failures_say_failed(): void
    {
        $this->firebase(Http::response(['error' => []], 500));
        Campaigns::saveLimits(['per_week' => 1, 'quiet_from' => 21, 'quiet_to' => 9]);
        $device = $this->opted('a');
        $campaign = $this->campaign();
        app(Campaigns::class)->send($campaign);
        $this->assertSame('failed', $campaign->refresh()->status);

        CampaignSend::query()->update(['ok' => true, 'person' => 'a999']);
        app(Campaigns::class)->send($second = $this->campaign());
        $this->assertSame(0, $second->sends()->count());
        $this->assertNotNull($device->fresh());
    }

    public function test_a_double_submit_makes_one_campaign(): void
    {
        $this->actingAs($this->superAdmin());
        $form = ['title_en' => 'Sale', 'body_en' => 'Ten off', 'link' => '/', 'audience' => 'everyone'];
        $this->post('/campaigns', $form)->assertSessionHasNoErrors();
        $this->post('/campaigns', $form)->assertSessionHasErrors('title_en');
        $this->assertSame(1, Campaign::count());
    }

    public function test_a_rolled_back_change_does_not_swallow_the_real_notice(): void
    {
        // No delivery charge, so no advance proof: these check notices, not the COD advance.
        \App\Support\Erp\CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 0, 'delivery_outside' => 0, 'cod_enabled' => true]);
        $this->firebase();
        $this->actingAs($this->superAdmin());
        $order = $this->api('POST', 'orders', $this->payload())->assertCreated()->json('token');
        $this->api('POST', 'devices', ['token' => $this->fcmToken('g'), 'platform' => 'android', 'locale' => 'en', 'order_tokens' => [$order]]);
        $id = app(\App\Services\Shop\WebOrderApproval::class)->approve(\App\Models\WebOrder::first(), 0, null)->id;

        rescue(fn () => DB::transaction(function () use ($id) {
            Notify::invoice($id, 'booked');
            throw new \RuntimeException('rolled back');
        }), report: false);
        Notify::invoice($id, 'booked');

        $this->assertContains('Parcel booked', $this->told('g'));
    }

    public function test_a_typed_reason_stays_off_the_lock_screen(): void
    {
        $notice = new Notice('order_rejected', ['number' => 'WEB-1', 'reason' => 'call Rahim ০১৭১২৩৪৫৬৭৮']);
        $this->assertStringNotContainsString('Rahim', $notice->text(push: true)[1]);
        $this->assertStringContainsString('Rahim', $notice->text()[1]);
    }
}
