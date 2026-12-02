<?php

namespace WeCom\Notify;

use Illuminate\Http\JsonResponse;

class Response
{
    public static function make(int $code, string $message, $data = null, int $httpStatus = 200, array $headers = []): JsonResponse
    {
        // never let proxies/caches store API responses
        $headers['Cache-Control'] = 'no-store';

        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $httpStatus, $headers);
    }

    public static function success(string $message, $data = null): JsonResponse
    {
        return self::make(0, $message, $data, 200);
    }

    public static function error(int $code, string $message, int $httpStatus, $data = null): JsonResponse
    {
        return self::make($code, $message, $data, $httpStatus);
    }
}
