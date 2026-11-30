<?php

namespace App\Providers;

use App\Http\Controllers\ApiDocsController;
use App\Support\ApiSpec;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * API docs UI (/docs/api) and spec (/docs/api.json): LOCAL ONLY. dedoc/scramble is a dev
 * dependency, so outside local it isn't even installed; its own default routes are off.
 */
class ApiDocsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (ApiSpec::available()) {
            Scramble::ignoreDefaultRoutes();
        }
    }

    public function boot(): void
    {
        if (ApiSpec::available() && $this->app->environment('local') && ! $this->app->routesAreCached()) {
            Route::get('docs/api', [ApiDocsController::class, 'ui']);
            Route::get('docs/api.json', [ApiDocsController::class, 'json']);
        }
    }
}
