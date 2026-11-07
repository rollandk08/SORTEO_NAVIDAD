<?php

namespace App\Providers;

use App\Domain\Draw\AtomicDrawService;
use App\Domain\Draw\Contracts\DrawService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DrawService::class, AtomicDrawService::class);
        $this->app->bind('db.connector.mysql', VerifiedMySqlConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::useOrigin(config('app.url'));
            URL::useAssetOrigin(config('app.url'));
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perMinute(5)->by('login:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.hash('sha256', is_string($email) ? strtolower($email) : '')),
            ];
        });
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(10)->by('invite:'.$request->ip()));
        RateLimiter::for('invitation-name', fn (Request $request) => Limit::perMinute(10)->by('name:'.$request->ip()));
    }
}
