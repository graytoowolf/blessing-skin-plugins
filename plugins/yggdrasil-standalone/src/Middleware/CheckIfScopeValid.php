<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\InvalidScopeException;
use LittleSkin\YggdrasilStandalone\Scope;

class CheckIfScopeValid
{
    public function handle(Request $request, \Closure $next)
    {
        $scope = $request->input('scope');
        if (empty($scope)) {
            return $next($request);
        }

        $requestedScopes = explode(' ', trim($scope));
        $validScopes = Scope::getAllScopes();

        foreach ($requestedScopes as $requestedScope) {
            if (!in_array($requestedScope, $validScopes) && !str_starts_with($requestedScope, 'Yggdrasil.')) {
                throw new InvalidScopeException(scope: $requestedScope);
            }
        }

        return $next($request);
    }
}
