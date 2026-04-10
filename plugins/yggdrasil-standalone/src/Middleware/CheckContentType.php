<?php

namespace YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;

class CheckContentType
{
    public function handle(Request $request, \Closure $next)
    {
        if (!$request->isJson()) {
            return json([
                'error' => 'Unsupported Media Type',
                'errorMessage' => trans('YggdrasilStandalone::middleware.content-type'),
            ]);
        }

        return $next($request);
    }
}
