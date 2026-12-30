<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        // Behind a proxy PHP may see plain HTTP; links and assets must still use the real scheme.
        str_starts_with((string) config('app.url'), 'https://') && \Illuminate\Support\Facades\URL::forceScheme('https');
        //
    }
}
