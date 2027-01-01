<?php

namespace Tests\Feature\Shop;

use App\Models\CustomerToken;
use App\Models\WebOrder;
use App\Support\Erp\CheckoutSettings;

/** One test per finding in docs/customer-app/test-api.md and test-ui.md. */
class ApiRegressionTest extends ApiTestCase
{
    public function test_an_out_of_range_id_is_404_not_500(): void
    {
        $token = CustomerToken::issue($this->account());
        $huge = '99999999999999999999';
        $this->api('GET', "products/$huge")->assertNotFound();
        $this->api('POST', "me/orders/$huge/cancel", [], $token)->assertNotFound();
        $this->api('POST', "me/favourites/$huge", [], $token)->assertNotFound();
    }

    public function test_a_phone_sent_as_a_list_is_a_field_error(): void
    {
        $this->api('POST', 'auth/register', ['name' => 'A', 'phone' => ['1'], 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->api('POST', 'orders', $this->payload(['phone' => ['1']]))->assertStatus(422)->assertJsonValidationErrors('phone');
        // The delivery endpoint needs a live link first, so its rules are checked directly.
        $this->assertTrue(validator(['phone' => ['1']], \App\Services\Inbox\DeliveryRequestService::rules())->errors()->has('phone'));
    }

    public function test_not_found_names_no_internal_class(): void
    {
        config(['app.debug' => false]);
        $this->api('GET', 'orders/nope')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    }

    public function test_a_malformed_authorization_header_is_not_a_guest(): void
    {
        foreach (['Token abc', 'Basic abc', 'Bearer'] as $header) {
            $this->api('POST', 'orders', $this->payload(), null, ['Authorization' => $header])->assertUnauthorized();
        }
        $this->assertSame(0, WebOrder::count());
    }

    public function test_a_retry_returns_the_order_even_after_the_method_was_removed(): void
    {
        $body = $this->payload(['payment_method' => 'bkash']);
        $first = $this->api('POST', 'orders', $body)->assertCreated()->json('token');
        CheckoutSettings::save(['bkash' => '', 'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true]);

        $this->api('POST', 'orders', $body)->assertCreated()->assertJsonPath('token', $first);
        $this->assertSame(1, WebOrder::count());
    }

    public function test_a_password_too_long_to_sign_in_with_is_refused(): void
    {
        $long = str_repeat('a1', 101);
        $this->api('POST', 'auth/register', ['name' => 'A', 'phone' => '01712345678', 'password' => $long, 'password_confirmation' => $long])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_field_errors_are_bangla_for_a_bangla_phone(): void
    {
        $errors = $this->api('POST', 'auth/register', ['password' => 'secret-pass-1', 'password_confirmation' => 'x'], null, ['Accept-Language' => 'bn'])->assertStatus(422)->json('errors');
        foreach (['name', 'phone', 'password'] as $field) {
            $this->assertMatchesRegularExpression('/\p{Bengali}/u', $errors[$field][0]);
            $this->assertDoesNotMatchRegularExpression('/field|required|match/i', $errors[$field][0]);
        }
    }
}
