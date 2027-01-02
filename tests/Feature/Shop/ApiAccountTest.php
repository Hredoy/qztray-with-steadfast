<?php

namespace Tests\Feature\Shop;

use App\Models\ApiToken;
use App\Models\CustomerAccount;
use App\Models\CustomerToken;
use App\Models\WebOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ApiAccountTest extends ApiTestCase
{
    private function credentials(): array
    {
        return ['phone' => '01712345678', 'password' => 'secret-pass-1'];
    }

    public function test_register_sign_in_and_sign_out(): void
    {
        $form = $this->credentials() + ['name' => 'Rahim', 'password_confirmation' => 'secret-pass-1'];
        $token = $this->api('POST', 'auth/register', $form)->assertCreated()->assertJsonPath('account.name', 'Rahim')->assertJsonPath('account.wishlist', [])->json('token');
        $this->assertDatabaseMissing('customer_tokens', ['token_hash' => $token]);
        $this->api('POST', 'auth/register', $form)->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->api('GET', 'me', token: $token)->assertOk()->assertJsonPath('phone', '01712345678')->assertJsonMissingPath('password');

        $other = $this->api('POST', 'auth/login', $this->credentials())->assertOk()->json('token');
        $this->api('POST', 'auth/logout', token: $token)->assertNoContent();
        $this->api('GET', 'me', token: $token)->assertUnauthorized();
        $this->api('GET', 'me', token: $other)->assertOk();
        $this->api('GET', 'me')->assertUnauthorized();
    }

    public function test_guessing_is_slowed_down(): void
    {
        $this->account();
        foreach (range(1, 5) as $i) {
            $this->api('POST', 'auth/login', ['password' => 'wrong-'.$i] + $this->credentials())->assertStatus(422);
        }
        $this->api('POST', 'auth/login', $this->credentials())->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_a_token_dies_when_disabled_reset_or_left_idle(): void
    {
        $account = $this->account();
        $token = $this->token($account);
        $account->update(['active' => false]);
        $this->api('GET', 'me', token: $token)->assertUnauthorized();
        $this->assertSame(0, CustomerToken::count());
        $this->api('POST', 'auth/login', $this->credentials())->assertStatus(422);

        $account->update(['active' => true]);
        $token = $this->token($account);
        $account->forceFill(['password' => 'staff-reset-9'])->save();
        $this->api('GET', 'me', token: $token)->assertUnauthorized();

        $token = $this->token($account);
        $this->travel(59)->days();
        $this->api('GET', 'me', token: $token)->assertOk();
        $this->travel(61)->days();
        $this->api('GET', 'me', token: $token)->assertUnauthorized();
    }

    public function test_changing_the_password_keeps_this_phone_only(): void
    {
        $account = $this->account();
        [$mine, $other] = [$this->token($account), $this->token($account)];
        $change = ['current_password' => 'secret-pass-1', 'password' => 'secret-pass-2', 'password_confirmation' => 'secret-pass-2'];
        $this->api('PUT', 'me/password', ['current_password' => 'nope'] + $change, $mine)->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->api('PUT', 'me/password', $change, $mine)->assertNoContent();
        $this->api('GET', 'me', token: $mine)->assertOk();
        $this->api('GET', 'me', token: $other)->assertUnauthorized();
    }

    public function test_staff_and_shopper_tokens_do_not_cross(): void
    {
        $plain = str_repeat('s', 64);
        ApiToken::create(['user_id' => $this->superAdmin()->id, 'name' => 'app', 'token_hash' => hash('sha256', $plain)]);
        $this->api('GET', 'me', token: $plain)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/mobile/auth/me', ['Authorization' => 'Bearer '.$this->token()])->assertUnauthorized();
    }

    public function test_profile_and_photo(): void
    {
        $token = $this->token();
        $this->api('POST', 'me', ['name' => 'Karim', 'address' => 'Road 2', 'zone' => 'outside', 'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)], $token)
            ->assertOk()->assertJsonPath('name', 'Karim')->assertJsonPath('zone', 'outside');
        Storage::disk('public')->assertExists(CustomerAccount::first()->avatar_path);
        $this->api('POST', 'me', ['name' => 'Karim', 'avatar' => UploadedFile::fake()->image('big.jpg')->size(3000)], $token)->assertStatus(422)->assertJsonValidationErrors('avatar');
    }

    public function test_orders_claim_cancel_and_payments_are_private(): void
    {
        $guest = $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')]))->json('token');
        $account = $this->account();
        $token = $this->token($account);
        $stranger = $this->token($this->account('01812345678'));

        $this->api('GET', 'me/orders', token: $token)->assertOk()->assertJsonPath('data', []);
        $this->api('POST', 'me/orders/claim', ['link' => $guest], $stranger)->assertStatus(422)->assertJsonValidationErrors('link');
        $this->api('POST', 'me/orders/claim', ['link' => "https://kawaicart.com/o/$guest"], $token)->assertNoContent();
        $this->api('GET', 'me/orders', token: $token)->assertJsonPath('data.0.token', $guest)->assertJsonPath('data.0.can_cancel', false)->assertJsonMissingPath('data.0.url');
        $this->api('GET', 'me/payments', token: $token)->assertJsonPath('data.0.method', 'bkash');
        $this->api('GET', 'me/payments', token: $stranger)->assertJsonPath('data', []);

        $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash']), $token)->assertCreated();
        $id = WebOrder::latest('id')->value('id');
        $this->api('POST', "me/orders/$id/cancel", token: $stranger)->assertNotFound();
        $this->api('POST', "me/orders/$id/cancel", token: $token)->assertNoContent();
        $this->api('POST', "me/orders/$id/cancel", token: $token)->assertStatus(422);
    }

    public function test_favourites(): void
    {
        $token = $this->token();
        $id = $this->v->product_id;
        $this->api('POST', "me/favourites/$id", token: $token)->assertOk()->assertJsonPath('saved', true);
        $this->api('GET', 'me/favourites', token: $token)->assertJsonPath('products.0.id', $id);
        $this->api('GET', 'me', token: $token)->assertJsonPath('wishlist', [$id]);
        $this->api('POST', "me/favourites/$id", token: $token)->assertJsonPath('saved', false);
        $this->api('POST', 'me/favourites/999999', token: $token)->assertNotFound();
        $this->api('POST', "me/favourites/$id")->assertUnauthorized();
    }
}
