<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| WeCom Notify API routes
|--------------------------------------------------------------------------
| Mounted under prefix `api/wecom` with the `api` middleware group
| (see bootstrap.php). Throttling is applied separately.
|
*/

Route::get('health', 'NotifyController@health')->name('wecom.health');

Route::match(['get', 'post'], 'send', 'NotifyController@send')
    ->middleware(['throttle:wecom-key', 'throttle:wecom-ip'])
    ->name('wecom.send');
