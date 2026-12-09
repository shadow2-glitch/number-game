<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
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
        $request = request();
        $forwardedProto = $request?->headers->get('X-Forwarded-Proto');

        if (app()->environment('production') && ($request?->secure() || $forwardedProto === 'https')) {
            URL::forceScheme('https');
        }
    }
}
