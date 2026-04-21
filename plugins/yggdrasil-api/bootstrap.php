<?php

use App\Models\User;
use App\Services\Hook;
use Blessing\Filter;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;
use Yggdrasil\Models\Token;

require __DIR__.'/src/Utils/helpers.php';

return function (Filter $filter, Dispatcher $events) {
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

    $callback = function ($model) {
        $new = $model->getAttribute('name');
        $original = $model->getOriginal('name');

        if (!$original || $original === $new) {
            return;
        }

        DB::table('uuid')->where('name', $new)->delete();
        DB::table('uuid')->where('name', $original)->update(['name' => $new]);
    };

    if (option('ygg_uuid_algorithm') == 'v3') {
        App\Models\Player::updating($callback);
    }

    if (option('ygg_show_config_section')) {
        $filter->add('grid:user.index', function ($grid) {
            $grid['widgets'][0][0][] = 'Yggdrasil::dnd';

            return $grid;
        });
        Hook::addScriptFileToPage(plugin('yggdrasil-api')->assets('dnd.js'), ['user']);
    }

    $events->listen('user.profile.updated', function (User $user, string $action) {
        if ($action !== 'password') {
            return;
        }

        $identification = $user->email;
        $tokens = Arr::wrap(Cache::get("yggdrasil-id-$identification"));
        array_walk($tokens, function (Token $token) {
            Cache::forget('yggdrasil-token-'.$token->accessToken);
        });
        Cache::forget("yggdrasil-id-$identification");
    });

    if (env('YGG_VERBOSE_LOG')) {
        Hook::addMenuItem('admin', 4, [
            'title' => 'Yggdrasil::log.title',
            'link' => 'admin/yggdrasil-log',
            'icon' => 'fa-history',
        ]);
    }

    Hook::addMenuItem('user', 4, [
        'title' => 'Yggdrasil::server.my_servers',
        'link' => 'user/servers',
        'icon' => 'fa-server',
    ]);

    Hook::addMenuItem('admin', 5, [
        'title' => 'Yggdrasil::server.admin_servers',
        'link' => 'admin/yggdrasil-servers',
        'icon' => 'fa-server',
    ]);

    Hook::addScriptFileToPage(plugin('yggdrasil-api')->assets('servers.js'), ['user/servers']);
    Hook::addScriptFileToPage(plugin('yggdrasil-api')->assets('server-manage.js'), ['user/servers/*/manage']);
    Hook::addScriptFileToPage(plugin('yggdrasil-api')->assets('admin-servers.js'), ['admin/yggdrasil-servers']);

    Hook::addRoute(function () {
        Route::namespace('Yggdrasil\Controllers')
            ->prefix('api/yggdrasil')
            ->group(__DIR__.'/routes.php');

        Route::middleware(['web', 'auth', 'role:admin'])
            ->namespace('Yggdrasil\Controllers')
            ->prefix('admin')
            ->group(function () {
                Route::get('yggdrasil-log', 'ConfigController@logPage');

                Route::post(
                    'plugins/config/yggdrasil-api/generate',
                    'ConfigController@generate'
                );

                Route::get('yggdrasil-servers', 'AdminServerController@page');
                Route::get('yggdrasil-servers/list', 'AdminServerController@listServers');
                Route::get('yggdrasil-servers/{id}', 'AdminServerController@showServer');
                Route::put('yggdrasil-servers/{id}', 'AdminServerController@adminUpdateServer');
                Route::delete('yggdrasil-servers/{id}', 'AdminServerController@adminDeleteServer');
                Route::delete('yggdrasil-servers/{serverId}/members/{userId}', 'AdminServerController@adminRemoveMember');
                Route::post('yggdrasil-servers/{serverId}/bans/{userId}', 'AdminServerController@adminBan');
                Route::delete('yggdrasil-servers/{serverId}/bans/{userId}', 'AdminServerController@adminUnban');
            });

        Route::middleware(['web', 'auth'])
            ->namespace('Yggdrasil\Controllers')
            ->prefix('user/servers')
            ->group(function () {
                Route::get('/', 'ServerController@page');
                Route::get('/list', 'ServerController@list');
                Route::post('/', 'ServerController@create');
                Route::post('/join', 'ServerController@join');
                Route::get('/invite/{code}', 'ServerController@invitePage');
                Route::get('/{id}', 'ServerController@show');
                Route::put('/{id}', 'ServerController@update');
                Route::delete('/{id}', 'ServerController@leave');
                Route::get('/{id}/manage', 'ServerController@managePage');

                Route::get('/{serverId}/members', 'ServerAdminController@members');
                Route::delete('/{serverId}/members/{userId}', 'ServerAdminController@removeMember');
                Route::put('/{serverId}/members/{userId}/role', 'ServerAdminController@setRole');
                Route::post('/{serverId}/members/{userId}/ban', 'ServerAdminController@ban');
                Route::post('/{serverId}/members/{userId}/unban', 'ServerAdminController@unban');

                Route::get('/{serverId}/applications', 'ServerAdminController@applications');
                Route::post('/{serverId}/applications/{applicationId}/approve', 'ServerAdminController@approveApplication');
                Route::post('/{serverId}/applications/{applicationId}/reject', 'ServerAdminController@rejectApplication');

                Route::get('/{serverId}/invites', 'ServerAdminController@invites');
                Route::post('/{serverId}/invites', 'ServerAdminController@createInvite');
                Route::delete('/{serverId}/invites/{inviteId}', 'ServerAdminController@deleteInvite');
            });
    });

    if (option('ygg_enable_ali')) {
        $kernel = app()->make(Illuminate\Contracts\Http\Kernel::class);
        $kernel->pushMiddleware(Yggdrasil\Middleware\AddApiIndicationHeader::class);
    }
};
