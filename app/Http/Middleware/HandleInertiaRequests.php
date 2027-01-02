<?php

namespace App\Http\Middleware;

use App\Models\InboxConversation;
use App\Models\StockTake;
use App\Models\WebOrder;
use App\Services\Shop\ShopCatalog;
use App\Support\Erp\ShopPages;
use App\Support\Feature;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $inbox = (bool) $request->user()?->can('inbox.use') && app(\App\Services\Inbox\Channels\ChannelRegistry::class)->connected() !== [];

        $webOrders = (bool) $request->user()?->can('web_orders.manage') && Feature::on('storefront');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'locale' => app()->getLocale(),
            'availableLocales' => ['en' => 'English', 'bn' => 'বাংলা'],
            'flags' => Feature::all(),
            'inbox' => $inbox,
            'webOrders' => $webOrders,
            ...($request->user() ? ['payroll' => (bool) $request->user()->can('payroll.manage')] : []),
            'shop' => fn () => $request->routeIs('home', 'shop.*') && Feature::on('storefront') ? $this->shopChrome($request) : null,
            'shopPolicies' => fn () => $request->routeIs('home', 'shop.*') && Feature::on('storefront') ? \App\Support\Erp\PolicyPages::published() : [],
            'webOrdersPending' => fn () => $webOrders ? WebOrder::where('status', 'pending')->count() + WebOrder::balanceWaiting()->count() : 0,
            'inboxUnread' => fn () => $inbox ? InboxConversation::where('unread_count', '>', 0)->count() : 0,
            'can' => [
                'finance_manage' => (bool) $request->user()?->can('finance.manage'),
                'prices_view' => (bool) $request->user()?->can('prices.view'),
                'prices_edit' => (bool) $request->user()?->can('prices.edit'),
            ],
            // Lazy: only queried when the stock-count flag is on; true until a stock take is applied.
            'stockUnverified' => fn () => Feature::on('stock_count') && ! StockTake::where('status', 'applied')->exists(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }

    /** Colour, logo, page links and the sections around product, checkout and order pages. */
    private function shopChrome(Request $request): array
    {
        $site = ShopPages::get();
        $zone = ['shop.product' => 'product', 'shop.checkout' => 'checkout', 'shop.order' => 'order'][$request->route()?->getName()] ?? null;

        return [
            'customer' => \Illuminate\Support\Facades\Auth::guard('customer')->user()?->name,
            'color' => $site['color'],
            'logo' => $site['logo'],
            'categories' => app(ShopCatalog::class)->categories(),
            'wishlist' => \Illuminate\Support\Facades\Auth::guard('customer')->user()?->favourites()->pluck('products.id')->all() ?? [],
            'pages' => array_map(fn ($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'title_bn' => $p['title_bn'] ?? null], $site['pages']),
            'zone' => $zone ? ShopPages::render($site[$zone], app(ShopCatalog::class)) : [],
        ];
    }
}
