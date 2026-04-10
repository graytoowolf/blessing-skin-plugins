<?php

namespace LittleSkin\YggdrasilStandalone\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use LittleSkin\YggdrasilStandalone\Services\OidcService;

class DiscoveryController extends Controller
{
    public function __construct(
        protected OidcService $oidcService
    ) {
    }

    public function discovery(): JsonResponse
    {
        return response()->json($this->oidcService->getDiscoveryDocument(), 200);
    }

    public function jwks(): JsonResponse
    {
        return response()->json($this->oidcService->getJwks(), 200);
    }
}
