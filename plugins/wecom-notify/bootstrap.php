<?php

namespace WeCom\Notify;

use App\Services\Hook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| WeCom Notify plugin bootstrap
|--------------------------------------------------------------------------
| Registers the plugin's routes, admin menu entry and the API service
| classes in the Laravel container.
|
*/

return function () {
    // --- Container bindings ---
    app()->singleton(WeComClient::class);
    app()->singleton(TokenManager::class);
    app()->singleton(MessageSender::class);
    app()->singleton(MessageValidator::class);
    app()->singleton(ApiKeyService::class);

    // --- Rate limiting: 30/min per API key, 60/min per IP ---
    RateLimiter::for('wecom-key', function ($request) {
        $key = $request->bearerToken() ?: $request->input('key', '');

        return $key !== ''
            ? Limit::perMinute(30)->by('wecom-key:'.hash('sha256', (string) $key))
            : Limit::perMinute(30)->by('wecom-key:anonymous:'.$request->ip());
    });

    RateLimiter::for('wecom-ip', function ($request) {
        return Limit::perMinute(60)->by('wecom-ip:'.$request->ip());
    });


    // --- Routes ---
    Hook::addRoute(function () {
        Route::namespace('WeCom\\Notify\\Controllers')
            ->prefix('api/wecom')
            ->middleware('api')
            ->group(__DIR__.'/routes/api.php');
    });

    // No custom admin menu item: the host automatically lists plugins that
    // declare `enchants.config` under "Plugin Config" in the sidebar.
};
