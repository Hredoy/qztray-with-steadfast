<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use ReflectionMethod;
use Tests\TestCase;

class UrlOriginTest extends TestCase
{
    public function test_alias_domains_keep_their_own_origin(): void
    {
        config(['app.url' => 'https://kawaicart.com']);

        foreach ([
            'kawaicart.com' => 'https://kawaicart.com/x',
            'vamiro.shop' => 'https://vamiro.shop/x',
            'www.kawaicart.com' => 'https://www.kawaicart.com/x',
            'evil.example' => 'https://kawaicart.com/x',
        ] as $host => $expected) {
            $this->app->instance('request', Request::create("http://{$host}/"));
            (new ReflectionMethod(AppServiceProvider::class, 'configureDefaults'))->invoke(new AppServiceProvider($this->app));

            $this->assertSame($expected, url('x'), $host);
        }
    }
}
