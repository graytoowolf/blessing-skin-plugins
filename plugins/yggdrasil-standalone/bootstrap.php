<?php

use App\Models\User;
use App\Services\Facades\Option;
use App\Services\Hook;
use Blessing\Filter;
use Blessing\Rejection;
use Illuminate\Console\Events\ArtisanStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use YggdrasilStandalone\Console\CreatePersonalAccessClient;
use YggdrasilStandalone\Console\FixUUIDTable;
use YggdrasilStandalone\Models\AccessToken;
use YggdrasilStandalone\Models\UUID;
use YggdrasilStandalone\Observers\UserObserver;
use YggdrasilStandalone\Scope;

require __DIR__.'/src/Utils/helpers.php';

return function (Dispatcher $events, Filter $filter, Request $request) {
    Passport::personalAccessTokensExpireIn(now()->addSeconds(intval(Option::get('ygg_token_expire_1'))));
    User::observe(UserObserver::class);

    if (env('YGG_VERBOSE_LOG')) {
        config(['logging.channels.ygg' => [
            'driver' => 'daily',
            'days' => env('YGG_VERBOSE_LOG_DAYS'),
            'path' => storage_path('logs/yggdrasil.log'),
        ]]);
    } else {
        config(['logging.channels.ygg' => [
            'driver' => 'monolog',
            'handler' => Monolog\Handler\NullHandler::class,
        ]]);
    }

    if (request()->is('api/yggdrasil/*')) {
        ygg_log_http_request_and_response();
    }

    $filter->add('can_add_player', function ($can, string $name) {
        if (option('ygg_uuid_algorithm') === 'v3') {
            $uuid = UUID::generateUuidV3($name);
            if (UUID::where('uuid', $uuid)->orWhere('name', $name)->count()) {
                return new Rejection('UUID 表数据错误，请联系站点管理员处理');
            }
        } else {
            if (UUID::where('name', $name)->count()) {
                return new Rejection('UUID 表数据错误，请联系站点管理员处理');
            }
        }

        return $can;
    });

    if (option('ygg_show_config_section')) {
        $filter->add('grid:user.index', function ($grid) {
            $grid['widgets'][0][0][] = 'YggdrasilStandalone::dnd';

            return $grid;
        });
        Hook::addScriptFileToPage(plugin('yggdrasil-standalone')->assets('dnd.js'), ['user']);
    }

    $events->listen(ArtisanStarting::class, function (ArtisanStarting $event) {
        $event->artisan->resolveCommands([
            CreatePersonalAccessClient::class,
            FixUUIDTable::class,
        ]);
    });
    $events->listen('user.profile.updated', function (User $user, string $action) {
        if ($action === 'password' || $action === 'email') {
            AccessToken::revokeAllForUser($user);
        }
    });
    $events->listen('player.added', 'YggdrasilStandalone\Listeners\OnPlayerAdded@handle');
    $events->listen('player.renamed', 'YggdrasilStandalone\Listeners\OnPlayerRenamed@handle');

    if (env('YGG_VERBOSE_LOG')) {
        Hook::addMenuItem('admin', 4, [
            'title' => 'YggdrasilStandalone::log.title',
            'link' => 'admin/yggdrasil-log',
            'icon' => 'fa-history',
        ]);
    }

    Hook::addRoute(function () {
        Route::namespace('YggdrasilStandalone\Controllers')
            ->group(function () {
                Route::prefix('api/yggdrasil')->group(__DIR__.'/routes.php');

                Route::prefix('admin')->middleware(['web', 'auth'])->group(function () {
                    Route::middleware('role:admin')
                        ->group(function () {
                            Route::get('yggdrasil-log', 'ConfigController@logPage');
                            Route::post(
                                'plugins/config/yggdrasil-standalone/generate',
                                'ConfigController@generate'
                            );
                        });
                });

                Route::prefix('yggc')->middleware(['web', 'auth'])->group(function () {
                    Route::get('authorize', 'AuthorizationController@authorize')
                        ->name('yggc.authorize');
                    Route::get('select-profile', 'AuthorizationController@showSelectProfile')
                        ->name('yggc.select-profile');
                    Route::post('select-profile', 'AuthorizationController@selectProfile');
                    Route::post('cancel', 'AuthorizationController@cancel')
                        ->name('yggc.cancel');
                });

                Route::prefix('oauth')->middleware(['web', 'auth'])->group(function () {
                    Route::get('link', 'DeviceFlowController@showVerify')
                        ->name('oauth.link');
                    Route::post('link', 'DeviceFlowController@verify')
                        ->name('oauth.link.verify');
                    Route::get('link/select-profile', 'DeviceFlowController@showSelectProfile')
                        ->name('oauth.device.select-profile');
                    Route::post('link/select-profile', 'DeviceFlowController@selectProfile');
                    Route::get('link/result', 'DeviceFlowController@result')
                        ->name('oauth.device.result');
                });

                Route::post('oauth/device_code', 'DeviceFlowController@deviceCode')
                    ->name('oauth.device_code');

                Route::post('oauth/token', 'DeviceFlowController@token')
                    ->name('oauth.token');

                Route::middleware(['api', 'YggdrasilStandalone\Middleware\CheckBearerTokenOAuth:'.Scope::OPENID])
                    ->get('yggc/userinfo', 'OIDCController@getUserInfo');

                Route::get('.well-known/openid-configuration', 'DiscoveryController@discovery');
                Route::get('.well-known/jwks.json', 'DiscoveryController@jwks');
            });
    });

    Hook::pushMiddleware('YggdrasilStandalone\Middleware\HandleCors');

    if (option('ygg_enable_ali')) {
        Hook::pushMiddleware('YggdrasilStandalone\Middleware\AddApiIndicationHeader');
    }

    if ($request->is('yggc/authorize') || $request->is('yggc/select-profile') || $request->is('oauth/link*')) {
        Hook::pushMiddleware('YggdrasilStandalone\Middleware\CheckIfScopeValid');
    }
};
