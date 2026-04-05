<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;

class CheckIfAuthServerDisabled
{
    public function handle(Request $request, \Closure $next)
    {
        if (option('ygg_disable_authserver') === 'true') {
            return json([
                'error' => 'ForbiddenOperationException',
                'errorMessage' => trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.authserver-disabled'),
            ]);
        }

        return $next($request);
    }
}
