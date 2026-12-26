<?php

namespace App\Http\Middleware;

use App\Models\InboxConversation;
use App\Models\Integration;
use App\Models\StockTake;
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
                'error'   => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }
}
