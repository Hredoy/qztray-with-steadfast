<?php

namespace Tests\Feature\Notifications;

use App\Models\Product;
use App\Models\PushToken;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Shop\ApiTestCase;

class NotificationEndpointsTest extends ApiTestCase
{
    use FakesFirebase;

    private function register(string $name = 'g', ?string $token = null, array $over = [])
    {
        return $this->api('POST', 'devices', $over + ['token' => $this->fcmToken($name), 'platform' => 'android', 'locale' => 'en'], $token);
    }

    private function bearer(User $user, string $plain): array
    {
        $user->apiTokens()->firstOrCreate(['token_hash' => hash('sha256', $plain)], ['name' => 't']);
        app('auth')->forgetGuards();

        return ['Authorization' => "Bearer $plain"];
    }

    public function test_offers_are_off_until_turned_on_and_a_device_needs_its_own_token(): void
    {
        $channels = $this->register()->assertOk()->json('channels');
        $this->assertSame(['orders' => true, 'payments' => true, 'stock' => true, 'offers' => false], array_column($channels, 'on', 'key'));

        $this->api('POST', 'devices/settings', ['token' => $this->fcmToken('g'), 'channels' => ['offers' => true]])->assertOk()->assertJsonPath('channels.3.on', true);
        $this->api('POST', 'devices/settings', ['token' => $this->fcmToken('g')])->assertJsonPath('channels.3.on', true);
        $this->api('POST', 'devices/settings', ['token' => $this->fcmToken('nobody'), 'channels' => ['offers' => true]])->assertNotFound();
        $this->api('POST', 'devices/settings', [])->assertStatus(422);
        $this->api('POST', 'devices/settings', ['token' => $this->fcmToken('g'), 'channels' => ['web_orders' => true]])->assertStatus(422);
        $this->register('g', null, ['token' => 'bad token!'])->assertStatus(422);
        $this->register('g', 'wrong')->assertUnauthorized();
        $this->api('GET', 'me/notifications')->assertUnauthorized();
        $this->api('POST', 'me/notifications/read')->assertUnauthorized();
    }

    public function test_signing_out_unlinks_the_phone_and_a_staff_token_is_never_taken_over(): void
    {
        $account = $this->account();
        $this->register('g', $this->token($account))->assertOk();
        $this->assertSame($account->id, PushToken::first()->customer_account_id);
        // Knowing the token is not enough to change a linked phone.
        $this->register('g', null, ['locale' => 'bn'])->assertOk()->assertJsonPath('channels', []);
        $this->assertSame([$account->id, 'en'], [PushToken::first()->customer_account_id, PushToken::first()->locale]);
        $this->api('POST', 'devices/settings', ['token' => $this->fcmToken('g'), 'channels' => ['offers' => true]])->assertNotFound();

        $this->staffDevice($this->superAdmin(), 's');
        $this->register('s')->assertOk();
        $this->assertNotNull(PushToken::where('token', $this->fcmToken('s'))->first()->user_id);
    }

    public function test_staff_app_registers_reads_and_switches(): void
    {
        $this->firebase();
        $headers = $this->bearer($boss = $this->superAdmin(), 'a');
        $this->postJson('/api/mobile/push-token', ['token' => 'junk'], $headers)->assertStatus(422);
        $this->postJson('/api/mobile/push-token', ['token' => $this->fcmToken('staff')], $headers)->assertOk();
        $this->getJson('/api/mobile/notification-settings', $headers)->assertOk()->assertJsonCount(4, 'channels')->assertJsonPath('channels.0.on', true);
        $this->putJson('/api/mobile/notification-settings', ['channels' => ['web_orders' => false]], $headers)->assertJsonPath('channels.0.on', false);
        $this->putJson('/api/mobile/notification-settings', ['channels' => ['offers' => true]], $headers)->assertStatus(422);

        \App\Services\Push\Notify::staff('web_order', ['number' => 'WEB-1']);
        $this->assertSame([], $this->told('staff'));
        $this->getJson('/api/mobile/notifications', $headers)->assertJsonPath('unread', 1)->assertJsonPath('items.0.body', 'WEB-1 is waiting.');
        $this->postJson('/api/mobile/notifications/read', [], $headers)->assertOk();
        $this->getJson('/api/mobile/notifications', $headers)->assertJsonPath('unread', 0);
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/mobile/notifications')->assertUnauthorized();
    }

    public function test_staff_are_told_only_what_their_role_allows(): void
    {
        $this->firebase();
        $this->staffDevice($this->superAdmin(), 'boss');
        $this->staffDevice(User::factory()->create(), 'nobody');
        $clerk = User::factory()->create();
        $role = Role::create(['name' => 'clerk']);
        app(\App\Services\Access\AccessManager::class)->saveRole($role, 'clerk', 'Clerk', ['web_orders.manage']);
        $clerk->roles()->attach($role);
        $this->staffDevice($clerk, 'clerk');

        \App\Services\Push\Notify::staff('web_order', ['number' => 'WEB-1']);
        \App\Services\Push\Notify::staff('inbox_message');

        $this->assertSame(['New web order', 'New inbox message'], $this->told('boss'));
        $this->assertSame(['New web order'], $this->told('clerk'));
        $this->assertSame([], $this->told('nobody'));
    }

    public function test_staff_website_pages_and_browser_registration(): void
    {
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false]);
        $boss = $this->superAdmin();
        $this->actingAs($boss)->get('/notifications')->assertOk()->assertInertia(fn ($p) => $p->component('notifications/Index')->has('channels', 4)->missing('push'));
        $this->postJson('/notifications/device', ['token' => $this->fcmToken('web')])->assertOk()->assertCookie('push_token', $this->fcmToken('web'));
        $this->assertSame('web', PushToken::first()->platform);
        $this->putJson('/notifications/settings', ['channels' => ['inbox' => false]])->assertOk();
        $this->assertSame(['inbox' => false], $boss->fresh()->notify_prefs);
        $this->post('/notifications/read')->assertRedirect();
        $this->withCookie('push_token', $this->fcmToken('web'))->post('/logout')->assertRedirect();
        $this->assertSame(0, PushToken::count());
    }

    public function test_the_shop_website_keeps_a_list_and_unlinks_on_sign_out(): void
    {
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false, 'fcm.web' => ['apiKey' => 'k', 'projectId' => 'p', 'messagingSenderId' => '1', 'appId' => 'a', 'vapidKey' => 'v']]);
        $account = $this->account();
        $this->postJson('/push/device', ['token' => $this->fcmToken('w'), 'platform' => 'web', 'locale' => 'en'])->assertOk();
        // A real sign-in: actingAs would make the shopper the default (staff) guard.
        $this->post('/account/login', ['phone' => '01712345678', 'password' => 'secret-pass-1'])->assertRedirect();
        $this->postJson('/push/device', ['token' => $this->fcmToken('w'), 'platform' => 'web', 'locale' => 'en'])->assertOk();
        $this->assertSame($account->id, PushToken::first()->customer_account_id);
        $this->get('/account/notifications')->assertOk()->assertInertia(fn ($p) => $p->component('shop/Notifications')->has('channels', 4)->where('push.apiKey', 'k'));
        $this->postJson('/push/settings', ['channels' => ['offers' => true]])->assertOk();
        $this->assertTrue($account->fresh()->notify_prefs['offers']);
        $this->withCookie('push_token', $this->fcmToken('w'))->post('/account/logout')->assertRedirect();
        $this->assertNull(PushToken::first()->customer_account_id);
    }

    public function test_wishlist_back_in_stock_and_low_stock_are_daily(): void
    {
        $this->firebase();
        $this->staffDevice($this->superAdmin(), 'boss');
        $account = $this->account();
        $this->register('mine', $this->token($account))->assertOk();
        $product = Product::find($this->v->product_id);
        $account->favourites()->attach($product);
        StockLevel::where('product_variant_id', $this->v->id)->update(['on_hand' => 0]);
        $this->v->update(['stock' => 0]);
        $this->artisan('notifications:daily')->assertSuccessful();
        $this->assertSame([], $this->told('mine'));

        StockLevel::where('product_variant_id', $this->v->id)->update(['on_hand' => 2]);
        $this->v->update(['stock' => 2, 'reorder_level' => 5]);
        $this->artisan('notifications:daily')->assertSuccessful();
        $this->artisan('notifications:daily')->assertSuccessful();

        $this->assertSame(['Back in stock'], $this->told('mine'));
        $this->assertContains('Low stock', $this->told('boss'));
        $this->assertSame(0, (int) DB::table('customer_favourites')->value('was_out'));
    }
}
