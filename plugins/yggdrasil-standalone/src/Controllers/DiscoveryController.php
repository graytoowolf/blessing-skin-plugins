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
        return json($this->oidcService->getDiscoveryDocument());
    }

    public function jwks(): JsonResponse
    {
        return json($this->oidcService->getJwks());
    }
}
