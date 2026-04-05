<?php

namespace LittleSkin\YggdrasilStandalone\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\ForbiddenOperationException;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\IllegalArgumentException;
use LittleSkin\YggdrasilStandalone\Models\AccessToken;

class CheckAccessToken
{
    public function handle(Request $request, \Closure $next)
    {
        $validation = Validator::make($request->all(), [
            'accessToken' => ['required', 'string'],
            'clientToken' => ['nullable', 'string'],
            'requestUser' => ['nullable', 'boolean'],
        ]);

        if (!$validation->fails()) {
            $accessToken = $request->input('accessToken');
            try {
                Log::channel('ygg')->info('User is authenticating with Access Token', [$accessToken]);
                $token = new AccessToken($accessToken);
                $valid = $request->is('api/yggdrasil/authserver/refresh') ? $token->isRefreshable() : $token->canJoinServer();
                if ($valid) {
                    Auth::setUser($token->owner);

                    return $next($request);
                } else {
                    throw new ForbiddenOperationException(trans('LittleSkin\\YggdrasilStandalone::exceptions.token.invalid'));
                }
            } catch (ForbiddenOperationException $e) {
                Log::channel('ygg')->info("Access Token [$accessToken] is invalid", [$e->getMessage()]);
                if ($request->is('api/yggdrasil/authserver/invalidate')) {
                    return response()->noContent();
                }
                throw $e;
            }
        }

        throw new IllegalArgumentException(trans('LittleSkin\\YggdrasilStandalone::exceptions.illegal'));
    }
}
