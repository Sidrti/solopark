<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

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
        Vite::prefetch(concurrency: 3);

        Livewire::setScriptRoute(function (array $handler, string $path) {
            // Keep both URLs in the route cache when debug settings differ between build and runtime.
            $debugRoute = Route::get($path, $handler);
            $productionRoute = Route::get(Str::replaceEnd('/livewire.js', '/livewire.min.js', $path), $handler);

            return config('app.debug') ? $debugRoute : $productionRoute;
        });
    }
}
