<?php

use Illuminate\Support\Facades\Route;

Route::any('', 'ConfigController@hello');

Route::prefix('authserver')
    ->middleware(['YggdrasilStandalone\Middleware\CheckContentType', 'YggdrasilStandalone\Middleware\CheckIfAuthServerDisabled'])
    ->group(function () {
        Route::middleware(['YggdrasilStandalone\Middleware\CheckLoginCredentials', 'YggdrasilStandalone\Middleware\Throttle'])
            ->group(function () {
                Route::post('authenticate', 'AuthController@authenticate');
                Route::post('signout', 'AuthController@signout');
            });

        Route::middleware(['YggdrasilStandalone\Middleware\CheckAccessToken'])
            ->group(function () {
                Route::post('refresh', 'AuthController@refresh');
                Route::post('validate', 'AuthController@validate');
                Route::post('invalidate', 'AuthController@invalidate');
            });
    });

Route::prefix('sessionserver/session/minecraft')->group(function () {
    Route::post('join', 'SessionController@joinServer')->middleware(['YggdrasilStandalone\Middleware\CheckAccessToken', 'YggdrasilStandalone\Middleware\CheckContentType']);
    Route::get('hasJoined', 'SessionController@hasJoinedServer');

    Route::get('profile/{uuid}', 'ProfileController@getProfileFromUuid');
});

Route::post('api/profiles/minecraft', 'ProfileController@searchMultipleProfiles');
Route::post('minecraftservices/minecraft/profile/lookup/bulk/byname', 'ProfileController@searchMultipleProfiles');
Route::post('api/minecraft/profile/lookup/bulk/byname', 'ProfileController@searchMultipleProfiles');

Route::get('api/users/profiles/minecraft/{username}', 'ProfileController@searchSingleProfile');
Route::get('minecraftservices/minecraft/profile/lookup/name/{username}', 'ProfileController@searchSingleProfile');
Route::get('api/minecraft/profile/lookup/name/{username}', 'ProfileController@searchSingleProfile');

Route::prefix('api/user/profile')
    ->middleware(['api', 'YggdrasilStandalone\Middleware\CheckBearerTokenYggdrasil'])
    ->group(function () {
        Route::put('{uuid}/{type}', 'ProfileController@uploadTexture');
        Route::delete('{uuid}/{type}', 'ProfileController@resetTexture');
    });

Route::get('minecraftservices/publickeys', 'ConfigController@getPublicKeys');
