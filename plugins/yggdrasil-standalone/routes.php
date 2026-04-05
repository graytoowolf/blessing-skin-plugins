<?php

use Illuminate\Support\Facades\Route;

Route::any('', 'ConfigController@hello');

Route::prefix('authserver')
    ->middleware(['LittleSkin\YggdrasilStandalone\Middleware\CheckContentType', 'LittleSkin\YggdrasilStandalone\Middleware\CheckIfAuthServerDisabled'])
    ->group(function () {
        Route::middleware(['LittleSkin\YggdrasilStandalone\Middleware\CheckLoginCredentials', 'LittleSkin\YggdrasilStandalone\Middleware\Throttle'])
            ->group(function () {
                Route::post('authenticate', 'AuthController@authenticate');
                Route::post('signout', 'AuthController@signout');
            });

        Route::middleware(['LittleSkin\YggdrasilStandalone\Middleware\CheckAccessToken'])
            ->group(function () {
                Route::post('refresh', 'AuthController@refresh');
                Route::post('validate', 'AuthController@validate');
                Route::post('invalidate', 'AuthController@invalidate');
            });
    });

Route::prefix('sessionserver/session/minecraft')->group(function () {
    Route::post('join', 'SessionController@joinServer')->middleware(['LittleSkin\YggdrasilStandalone\Middleware\CheckAccessToken', 'LittleSkin\YggdrasilStandalone\Middleware\CheckContentType']);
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
    ->middleware(['api', 'LittleSkin\YggdrasilStandalone\Middleware\CheckBearerTokenYggdrasil'])
    ->group(function () {
        Route::put('{uuid}/{type}', 'ProfileController@uploadTexture');
        Route::delete('{uuid}/{type}', 'ProfileController@resetTexture');
    });

Route::get('minecraftservices/publickeys', 'ConfigController@getPublicKeys');
