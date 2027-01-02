<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->alias([
            'mobile.auth' => \App\Http\Middleware\AuthenticateApiToken::class,
            'shop.customer' => \App\Http\Middleware\ShopCustomer::class,
            'shop.open' => \App\Http\Middleware\ShopOpen::class,
            'customer.token' => \App\Http\Middleware\CustomerTokenAuth::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            \App\Http\Middleware\CheckShopCustomer::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Day 77: repair/refresh the last two days every night (event hooks keep the current day fresh during it).
        $schedule->command('erp:build-summaries --days=2')->dailyAt('00:30')->withoutOverlapping();
        $schedule->command('invoices:sync-delivery-status')
            ->daily()
            ->withoutOverlapping();
        $schedule->command('inbox:followup-reminders')->dailyAt('09:00')->timezone(\App\Models\InboxConversation::FOLLOWUP_TIMEZONE)->withoutOverlapping();
        $schedule->command('notifications:reminders')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('notifications:daily')->dailyAt('10:00')->timezone('Asia/Dhaka')->withoutOverlapping();
        $schedule->command('campaigns:send')->everyFiveMinutes()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The default 404 names the model class, even with debug off.
        $exceptions->render(fn (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) => $request->is('api/shop/*') ? response()->json(['message' => 'Not found.'], 404) : null);
    })->create();
