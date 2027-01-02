<?php

namespace Tests\Feature\Shop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_gets_the_app_link_only_when_the_apk_has_been_uploaded(): void
    {
        config(['features.storefront' => true]);
        Storage::fake('public');

        $this->get('/')->assertInertia(fn ($page) => $page->where('shop.appUrl', null));

        Storage::disk('public')->put('app/kawaiicart.apk', 'apk');

        $this->get('/')->assertInertia(fn ($page) => $page->where('shop.appUrl', fn ($url) => str_contains($url, 'app/kawaiicart.apk?v=')));
    }
}
