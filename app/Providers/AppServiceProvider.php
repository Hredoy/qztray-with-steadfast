<?php

namespace App\Providers;

use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->applyIntegrationCredentials();

        // Signing out in a browser stops its notifications: a staff device is forgotten, a shopper's unlinked.
        \Illuminate\Support\Facades\Event::listen(function (\Illuminate\Auth\Events\Logout $event) {
            // A long-lived cookie, not the session: the browser may have turned them on many sign-ins ago.
            $token = request()->cookie('push_token');
            if (! $token) {
                return;
            }
            $event->guard === 'customer'
                ? \App\Models\PushToken::unlink(\App\Models\PushToken::where('token', $token))
                : \App\Models\PushToken::where('token', $token)->whereNotNull('user_id')->delete();
        });

        // null (not false) lets normal gates/policies decide for everyone else.
        Gate::before(fn ($user) => $user->isSuperAdmin() ? true : null);
        foreach (\App\Support\Permissions::names() as $p) {
            Gate::define($p, fn ($user) => $user->hasPermission($p));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );

        $appUrl = (string) config('app.url');

        if (str_starts_with($appUrl, 'https://')) {
            // Other domains that serve the shop keep their own origin, or browsers block their scripts.
            // A fixed list, so a forged Host header never ends up in a link.
            $host = request()->getHost();
            URL::useOrigin(in_array($host, ['vamiro.shop', 'www.kawaicart.com'], true) ? "https://{$host}" : $appUrl);
            URL::forceScheme('https');
        }
    }

    /**
     * Let credentials saved on the Integrations settings page override the
     * .env-driven defaults at runtime, for every courier/integration service.
     */
    protected function applyIntegrationCredentials(): void
    {
        try {
            $steadfast = Integration::credentials('steadfast');
            if (! empty($steadfast)) {
                config([
                    'steadfast.base_url' => $steadfast['base_url'] ?? config('steadfast.base_url'),
                    'steadfast.api_key' => $steadfast['api_key'] ?? config('steadfast.api_key'),
                    'steadfast.secret_key' => $steadfast['secret_key'] ?? config('steadfast.secret_key'),
                    'services.steadfast.base_url' => $steadfast['base_url'] ?? config('services.steadfast.base_url'),
                    'services.steadfast.api_key' => $steadfast['api_key'] ?? config('services.steadfast.api_key'),
                    'services.steadfast.secret_key' => $steadfast['secret_key'] ?? config('services.steadfast.secret_key'),
                    'services.steadfast.store_name' => $steadfast['store_name'] ?? config('services.steadfast.store_name'),
                    'services.steadfast.store_id' => $steadfast['store_id'] ?? config('services.steadfast.store_id'),
                ]);
            }

            $pathao = Integration::credentials('pathao_courier');
            if (! empty($pathao)) {
                config([
                    'services.pathao.base_url' => $pathao['base_url'] ?? config('services.pathao.base_url'),
                    'services.pathao.client_id' => $pathao['client_id'] ?? config('services.pathao.client_id'),
                    'services.pathao.client_secret' => $pathao['client_secret'] ?? config('services.pathao.client_secret'),
                    'services.pathao.username' => $pathao['username'] ?? config('services.pathao.username'),
                    'services.pathao.password' => $pathao['password'] ?? config('services.pathao.password'),
                    'services.pathao.store_id' => $pathao['store_id'] ?? config('services.pathao.store_id'),
                    'services.pathao.store_name' => $pathao['store_name'] ?? config('services.pathao.store_name'),
                    'services.pathao.webhook_secret' => $pathao['webhook_secret'] ?? config('services.pathao.webhook_secret'),
                ]);
            }

            $carrybee = Integration::credentials('carrybee');
            if (! empty($carrybee)) {
                config([
                    'services.carrybee.base_url' => $carrybee['base_url'] ?? config('services.carrybee.base_url'),
                    'services.carrybee.client_id' => $carrybee['client_id'] ?? config('services.carrybee.client_id'),
                    'services.carrybee.client_secret' => $carrybee['client_secret'] ?? config('services.carrybee.client_secret'),
                    'services.carrybee.client_context' => $carrybee['client_context'] ?? config('services.carrybee.client_context'),
                    'services.carrybee.store_id' => $carrybee['store_id'] ?? config('services.carrybee.store_id'),
                    'services.carrybee.store_name' => $carrybee['store_name'] ?? config('services.carrybee.store_name'),
                    'services.carrybee.webhook_secret' => $carrybee['webhook_secret'] ?? config('services.carrybee.webhook_secret'),
                ]);
            }
        } catch (QueryException) {
            // integrations table may not exist yet (fresh install before migrations run)
        }
    }
}
