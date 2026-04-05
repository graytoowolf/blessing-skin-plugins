<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\InsufficientScopeException;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\InvalidTokenException;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\UnauthorizedException;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\ForbiddenOperationException;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\IllegalArgumentException;
use LittleSkin\YggdrasilStandalone\Models\AccessToken;

class CheckBearerTokenOAuth
{
    public function handle(Request $request, \Closure $next, ?string $scope = null)
    {
        if ($bearerToken = $request->bearerToken()) {
            try {
                $token = new AccessToken($bearerToken);
                if ($token->isValid()) {
                    if (empty($scope) || $token->can($scope)) {
                        Auth::setUser($token->owner);

                        return $next($request);
                    } else {
                        throw new InsufficientScopeException(scope: $scope);
                    }
                }
            } catch (ForbiddenOperationException|IllegalArgumentException $e) {
                throw new InvalidTokenException(scope: $scope);
            }
        }

        throw new UnauthorizedException(scope: $scope);
    }
}
