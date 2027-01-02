<?php

namespace Tests\Feature\Notifications;

use App\Models\Campaign;
use App\Models\CampaignSend;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerGroup;
use App\Models\PushToken;
use App\Models\User;
use App\Services\Push\Campaigns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use FakesFirebase, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false]);
        // Noon in Dhaka.
        $this->dhaka('2027-03-01 12:00');
        $this->firebase();
    }

    /** The app runs in UTC; travelling with another zone would change how saved times are read. */
    private function dhaka(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    private function account(string $phone, bool $offers): CustomerAccount
    {
        return CustomerAccount::create(['name' => 'A', 'phone' => $phone, 'phone_key' => substr($phone, -10), 'password' => 'secret-pass-1', 'notify_prefs' => ['offers' => $offers]]);
    }

    private function device(string $name, ?CustomerAccount $account = null, array $over = []): PushToken
    {
        return PushToken::create($over + ['token' => $this->fcmToken($name), 'customer_account_id' => $account?->id]);
    }

    private function campaign(array $over = []): Campaign
    {
        return Campaign::create($over + ['title_en' => 'Sale', 'title_bn' => 'ছাড়', 'body_en' => 'Ten off', 'scheduled_at' => now()]);
    }

    public function test_only_the_permission_opens_campaigns(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/campaigns')->assertForbidden();
        $this->post('/campaigns', [])->assertForbidden();
        $this->put('/campaigns/limits', [])->assertForbidden();
        $this->post('/campaigns/'.$this->campaign()->id.'/cancel')->assertForbidden();
        $this->actingAs($this->superAdmin())->get('/campaigns')->assertOk()->assertInertia(fn ($p) => $p->component('campaigns/Index')->where('configured', true)->has('campaigns', 1));
    }

    public function test_saving_testing_cancelling_and_limits(): void
    {
        $this->actingAs($boss = $this->superAdmin());
        $form = ['title_en' => 'Sale', 'body_en' => 'Ten off', 'link' => '/shop/p/3', 'audience' => 'everyone'];
        $this->post('/campaigns', ['link' => 'https://evil.test'] + $form)->assertSessionHasErrors('link');
        $this->post('/campaigns', ['audience' => 'group', 'audience_value' => 999] + $form)->assertSessionHasErrors('audience_value');
        $this->post('/campaigns', ['test' => true] + $form)->assertSessionHasErrors('test');
        PushToken::create(['token' => $this->fcmToken('boss'), 'user_id' => $boss->id]);
        $this->post('/campaigns', ['test' => true] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['Sale'], $this->told('boss'));
        $this->assertSame(0, Campaign::count());

        $this->post('/campaigns', ['scheduled_at' => '2027-03-02 10:00', 'image' => UploadedFile::fake()->image('a.jpg')] + $form)->assertSessionHasNoErrors();
        $campaign = Campaign::first();
        $this->assertSame('2027-03-02 10:00', $campaign->scheduled_at->timezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertNotNull($campaign->image);
        $this->post("/campaigns/{$campaign->id}/cancel");
        $this->assertSame('cancelled', $campaign->fresh()->status);

        $this->put('/campaigns/limits', ['per_week' => 3, 'quiet_from' => 22, 'quiet_to' => 8])->assertSessionHasNoErrors();
        $this->assertSame(['per_week' => 3, 'quiet_from' => 22, 'quiet_to' => 8], Campaigns::limits());
    }

    public function test_only_opted_in_shoppers_get_it_in_their_language_and_opens_are_counted(): void
    {
        $this->device('in', $this->account('01711111111', true), ['locale' => 'bn']);
        $this->device('out', $this->account('01722222222', false));
        $this->device('guest', null, ['notify_prefs' => ['offers' => true]]);
        $this->device('silent');
        $this->device('web', null, ['platform' => 'web', 'notify_prefs' => ['offers' => true]]);
        PushToken::create(['token' => $this->fcmToken('staff'), 'user_id' => $this->superAdmin()->id]);
        $campaign = $this->campaign(['link' => '/pages/sale']);

        $this->artisan('campaigns:send')->assertSuccessful();

        $this->assertSame(['ছাড়'], $this->told('in'));
        $this->assertSame(['Sale'], $this->told('guest'));
        $this->assertSame([[], [], []], [$this->told('out'), $this->told('silent'), $this->told('staff')]);
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(3, CampaignSend::where('ok', true)->count());

        $this->postJson('/api/shop/notifications/open', ['token' => $this->fcmToken('guest'), 'campaign' => $campaign->id])->assertOk();
        $url = collect($this->pushes())->first(fn ($p) => str_starts_with($p['token'], 'tok-web-'))['data']['url'];
        $this->get($url)->assertRedirect('/pages/sale');
        $this->get('/push/open/1')->assertForbidden();
        $this->assertSame(2, CampaignSend::whereNotNull('opened_at')->count());
    }

    public function test_audiences(): void
    {
        $group = CustomerGroup::create(['name' => 'VIP']);
        Customer::create(['name' => 'V', 'phone' => '+880 1711-111111', 'customer_group_id' => $group->id]);
        $this->device('vip', $this->account('01711111111', true));
        $this->device('plain', $this->account('01722222222', true));
        $this->device('guest', null, ['notify_prefs' => ['offers' => true]]);
        $count = fn (array $c) => app(Campaigns::class)->audience(new Campaign($c))->count();

        $this->assertSame(3, $count(['audience' => 'everyone']));
        $this->assertSame(2, $count(['audience' => 'accounts']));
        $this->assertSame(1, $count(['audience' => 'group', 'audience_value' => $group->id]));
        $this->assertSame(1, $count(['audience' => 'segment', 'audience_value' => 'none']));
        $this->assertSame(0, $count(['audience' => 'segment', 'audience_value' => 'champion']));
    }

    public function test_quiet_hours_hold_it_back(): void
    {
        $this->device('guest', null, ['notify_prefs' => ['offers' => true]]);
        foreach (['21:00', '23:30', '02:00', '08:59'] as $time) {
            $this->dhaka("2027-03-02 $time");
            $campaign = $this->campaign();
            $this->artisan('campaigns:send');
            $this->assertSame('scheduled', $campaign->fresh()->status, $time);
            $campaign->delete();
        }
        $campaign = $this->campaign();
        $this->dhaka('2027-03-02 09:00');
        $this->artisan('campaigns:send');
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_nobody_gets_more_than_two_a_week(): void
    {
        $this->device('guest', null, ['notify_prefs' => ['offers' => true]]);
        foreach (range(1, 3) as $i) {
            $this->campaign(['title_en' => "C$i"]);
        }
        $this->artisan('campaigns:send');
        $this->assertSame(['C1', 'C2'], $this->told('guest'));

        $this->travel(8)->days();
        $this->campaign(['title_en' => 'C4']);
        $this->artisan('campaigns:send');
        $this->assertSame(['C1', 'C2', 'C4'], $this->told('guest'));
    }

    public function test_without_a_key_it_waits_and_goes_stale_after_a_day(): void
    {
        config(['fcm.credentials' => null]);
        $campaign = $this->campaign();
        $this->artisan('campaigns:send')->assertSuccessful();
        $this->assertSame('scheduled', $campaign->fresh()->status);
        $this->travel(25)->hours();
        $this->artisan('campaigns:send');
        $this->assertSame('missed', $campaign->fresh()->status);
        Http::assertNothingSent();
    }
}
