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
        // Before /install completes (e.g. fresh shared hosting without migrations yet),
        // force file-based session and cache drivers so the installer never queries missing DB tables.
        if (! app()->runningUnitTests() && ! is_file(config('cdquiz.install_lock_path', storage_path('app/.installed')))) {
            config([
                'session.driver' => 'file',
                'cache.default' => 'file',
            ]);
        }
    }
}
