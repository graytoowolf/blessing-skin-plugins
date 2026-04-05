<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AddApiIndicationHeader
{
    public function handle(Request $request, \Closure $next)
    {
        $response = $next($request);

        if ($request->is('api/yggdrasil/*')) {
            $response->header('X-Authlib-Injector-API-Location', url('api/yggdrasil'));
        }

        return $response;
    }
}
