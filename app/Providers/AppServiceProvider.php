<?php

namespace App\Providers;

use App\Services\BC\BackofficeClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BackofficeClient::class, fn () => new BackofficeClient(
            (string) config('bc.email'),
            (string) config('bc.password'),
            (string) config('bc.totp_secret'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
