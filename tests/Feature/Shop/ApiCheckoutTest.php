<?php

namespace Tests\Feature\Shop;

use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use Illuminate\Http\UploadedFile;

class ApiCheckoutTest extends ApiTestCase
{
    public function test_a_quote_is_priced_on_the_server_without_internal_pricing(): void
    {
        $this->api('POST', 'quote', $this->payload(['items' => [['variant_id' => $this->v->id, 'qty' => 2]]]))
            ->assertOk()->assertJsonPath('total', 260)->assertJsonPath('lines.0.unit_price', 100)->assertJsonMissingPath('pricing');
        $this->api('POST', 'quote', $this->payload(['items' => [['variant_id' => 999999, 'qty' => 1]]]))->assertStatus(422)->assertJsonValidationErrors('items.0.qty');
    }

    public function test_the_same_key_twice_is_one_order_and_the_link_hides_the_buyer(): void
    {
        $data = $this->payload();
        $first = $this->api('POST', 'orders', $data)->assertCreated()->assertJsonPath('order.total', 160);
        $this->api('POST', 'orders', $data)->assertCreated()->assertJsonPath('token', $first->json('token'));
        $this->assertSame(1, WebOrder::count());
        $this->assertNull(WebOrder::first()->account_id);

        $view = $this->api('GET', 'orders/'.$first->json('token'))->assertOk()->assertJsonPath('number', WebOrder::first()->number)->assertJsonPath('methods', ['bkash']);
        foreach (['name', 'phone', 'address'] as $private) {
            $view->assertJsonMissingPath($private);
        }
        $this->assertStringNotContainsString('01712345678', $view->getContent());
        $this->api('GET', 'orders/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_a_screenshot_goes_in_with_the_order_or_later(): void
    {
        $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash', 'trx_id' => 'T1', 'screenshot' => UploadedFile::fake()->image('pay.jpg')]))->assertCreated();
        $this->assertSame(1, WebPaymentProof::count());

        $token = $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash']))->assertCreated()->assertJsonPath('order.can_pay', true)->json('token');
        $this->api('POST', "orders/$token/payments", ['payment_method' => 'cod'])->assertStatus(422)->assertJsonValidationErrors(['payment_method', 'screenshot']);
        $pay = ['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('pay.png')];
        $this->api('POST', "orders/$token/payments", $pay)->assertOk()->assertJsonPath('order.can_pay', false);
        $this->api('POST', "orders/$token/payments", $pay)->assertStatus(422)->assertJsonValidationErrors('screenshot');
        $this->api('POST', "orders/$token/payments", ['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertStatus(422);
    }

    public function test_a_signed_in_shopper_owns_the_order_and_a_bad_token_is_never_a_guest(): void
    {
        $account = $this->account();
        $this->api('POST', 'orders', $this->payload(), $this->token($account))->assertCreated();
        $this->assertSame($account->id, WebOrder::first()->account_id);
        $this->api('POST', 'orders', $this->payload(), 'wrong-token')->assertUnauthorized();
        $this->assertSame(1, WebOrder::count());
    }

    public function test_the_open_order_limit_applies(): void
    {
        foreach (range(1, 3) as $i) {
            $this->api('POST', 'orders', $this->payload())->assertCreated();
        }
        $this->api('POST', 'orders', $this->payload())->assertStatus(422)->assertJsonValidationErrors('phone');
        // Ten checkouts in ten minutes from one address, then 429.
        foreach (range(1, 6) as $i) {
            $this->api('POST', 'orders', $this->payload());
        }
        $this->api('POST', 'orders', $this->payload())->assertStatus(429);
    }
}
