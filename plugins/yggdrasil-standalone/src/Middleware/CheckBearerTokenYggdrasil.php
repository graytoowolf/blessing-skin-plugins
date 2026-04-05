<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\ForbiddenOperationException;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\UnauthorizedException;
use LittleSkin\YggdrasilStandalone\Models\AccessToken;

class CheckBearerTokenYggdrasil
{
    public function handle(Request $request, \Closure $next)
    {
        if ($accessToken = $request->bearerToken()) {
            Log::channel('ygg')->info('User is authenticating with Access Token', [$accessToken]);
            try {
                $token = new AccessToken($accessToken);
                if ($token->canJoinServer() && $token->selectedProfile == $request->route('uuid')) {
                    Auth::setUser($token->owner);

                    return $next($request);
                }
            } catch (ForbiddenOperationException $e) {
                Log::channel('ygg')->info("Access Token [$accessToken] is invalid", [$e->getMessage()]);
            }
        }

        throw new UnauthorizedException(trans('LittleSkin\\YggdrasilStandalone::exceptions.token.bearer'));
    }
}
