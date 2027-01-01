<?php

namespace Tests\Feature\Shop;

use App\Support\Erp\PolicyPages;
use App\Support\Erp\ShopPages;

class ApiCatalogTest extends ApiTestCase
{
    public function test_config_home_list_and_product_carry_only_public_fields(): void
    {
        PolicyPages::save('terms', 'Be kind.');
        $this->api('GET', 'config')->assertOk()->assertJsonPath('storefront', true)->assertJsonPath('color', '#c2246b')
            ->assertJsonPath('policies', ['terms'])->assertJsonPath('methods', ['cod', 'bkash'])->assertJsonPath('payment.delivery_outside', 120)->assertJsonMissingPath('payment.cod_enabled');
        $this->api('GET', 'home')->assertOk()->assertJsonPath('blocks.0.type', 'banner')->assertJsonStructure(['categories']);
        $this->api('GET', 'products')->assertOk()->assertJsonPath('data.0.name', 'Drop')->assertJsonPath('per_page', 24);
        $this->api('GET', 'products?q=zzz')->assertOk()->assertJsonPath('data', []);

        $response = $this->api('GET', 'products/'.$this->v->product_id)->assertOk()->assertJsonPath('variants.0.price', 100)->assertJsonPath('variants.0.state', 'in_stock');
        foreach (['cost_price', 'avg_cost', 'stock', 'funder', 'on_hand'] as $secret) {
            $this->assertStringNotContainsString('"'.$secret, $response->getContent());
        }
        $this->api('GET', 'products/999999')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_sections_pages_and_policies(): void
    {
        ShopPages::save(['product' => [['type' => 'text', 'title' => 'Note']], 'pages' => [['slug' => 'about', 'title' => 'About', 'title_bn' => 'পরিচিতি', 'blocks' => [['type' => 'text', 'body' => 'Hi']]]]]);
        PolicyPages::save('refund', 'Seven days.');

        $this->api('GET', 'sections/product')->assertOk()->assertJsonPath('blocks.0.title', 'Note');
        $this->api('GET', 'sections/home')->assertNotFound();
        $this->api('GET', 'pages/about')->assertOk()->assertJsonPath('title_bn', 'পরিচিতি')->assertJsonPath('blocks.0.body', 'Hi');
        $this->api('GET', 'pages/none')->assertNotFound();
        $this->api('GET', 'policies/refund')->assertOk()->assertJsonPath('text', 'Seven days.');
        $this->api('GET', 'policies/delivery')->assertNotFound();
    }

    public function test_the_flags_switch_the_api_off(): void
    {
        config(['features.storefront_checkout' => false]);
        $this->api('GET', 'config')->assertOk()->assertJsonPath('checkout', false);
        $this->api('POST', 'quote', $this->payload())->assertNotFound();
        $this->api('POST', 'orders', $this->payload())->assertNotFound();

        config(['features.storefront' => false]);
        $this->api('GET', 'config')->assertOk()->assertJsonPath('storefront', false)->assertJsonPath('methods', []);
        foreach (['home', 'products', 'products/'.$this->v->product_id, 'orders/abc', 'me'] as $path) {
            $this->api('GET', $path)->assertNotFound();
        }
    }

    public function test_the_locale_follows_the_header_and_requests_are_limited(): void
    {
        $body = $this->payload(['items' => [['variant_id' => $this->v->id, 'qty' => 10]], 'coupon' => 'NOPE']);
        $this->api('POST', 'quote', $body, headers: ['Accept-Language' => 'bn'])->assertStatus(422)->assertJsonPath('errors.coupon.0', 'কুপনটি ব্যবহার করা যাবে না।');
        foreach (range(1, 120) as $i) {
            $last = $this->api('GET', 'config');
        }
        $last->assertStatus(429)->assertHeader('Retry-After');
    }
}
