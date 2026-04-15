<?php

namespace YggdrasilStandalone\Controllers;

use Defuse\Crypto\Crypto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use YggdrasilStandalone\Models\Profile;
use YggdrasilStandalone\Models\User;
use YggdrasilStandalone\Models\UUID;
use YggdrasilStandalone\Scope;
use YggdrasilStandalone\Services\OidcService;

class DeviceFlowController extends Controller
{
    protected int $deviceCodeExpiresIn = 300;
    protected int $pollingInterval = 5;
    protected int $userCodeLength = 8;

    public function deviceCode(Request $request): JsonResponse
    {
        $validation = Validator::make($request->all(), [
            'client_id' => ['required', 'string'],
            'scope' => ['nullable', 'string'],
        ]);

        if ($validation->fails()) {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'Missing required parameters',
            ], Response::HTTP_BAD_REQUEST);
        }

        $client = Client::where('id', $request->input('client_id'))->first();
        if (!$client) {
            return response()->json([
                'error' => 'invalid_client',
                'error_description' => 'Unknown client',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $scopes = $request->input('scope', 'openid');
        $userCode = $this->generateUserCode();
        $deviceCode = $this->generateDeviceCode();

        DB::table('oauth_device_codes')->insert([
            'id' => Str::uuid()->toString(),
            'user_code' => $userCode,
            'device_code' => $deviceCode,
            'client_id' => $client->id,
            'scopes' => $scopes,
            'revoked' => false,
            'expires_at' => now()->addSeconds($this->deviceCodeExpiresIn),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Log::channel('ygg')->info("Device code created for client [{$client->id}], user_code: {$userCode}");

        return response()->json([
            'user_code' => $userCode,
            'device_code' => $deviceCode,
            'verification_uri' => url('/oauth/link'),
            'verification_uri_complete' => url('/oauth/link?user_code=' . $userCode),
            'expires_in' => $this->deviceCodeExpiresIn,
            'interval' => $this->pollingInterval,
        ]);
    }

    public function token(Request $request): JsonResponse
    {
        $grantType = $request->input('grant_type');

        if ($grantType === 'refresh_token') {
            return $this->handleRefreshToken($request);
        }

        return $this->handleDeviceCode($request);
    }

    protected function handleDeviceCode(Request $request): JsonResponse
    {
        $validation = Validator::make($request->all(), [
            'grant_type' => ['required', 'in:urn:ietf:params:oauth:grant-type:device_code'],
            'device_code' => ['required', 'string'],
            'client_id' => ['required', 'string'],
        ]);

        if ($validation->fails()) {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'Missing required parameters',
            ], Response::HTTP_BAD_REQUEST);
        }

        $client = Client::where('id', $request->input('client_id'))->first();
        if (!$client) {
            return response()->json([
                'error' => 'invalid_client',
                'error_description' => 'Unknown client',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $deviceCode = DB::table('oauth_device_codes')
            ->where('device_code', $request->input('device_code'))
            ->where('client_id', $client->id)
            ->first();

        if (!$deviceCode) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Invalid device code',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($deviceCode->revoked) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Device code has been revoked',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (now()->isAfter($deviceCode->expires_at)) {
            return response()->json([
                'error' => 'expired_token',
                'error_description' => 'Device code has expired',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($deviceCode->user_id === null) {
            return response()->json([
                'error' => 'authorization_pending',
                'error_description' => 'Authorization is pending',
            ], Response::HTTP_BAD_REQUEST);
        }

        $user = User::find($deviceCode->user_id);
        if (!$user) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'User not found',
            ], Response::HTTP_BAD_REQUEST);
        }

        $scopes = explode(' ', $deviceCode->scopes);
        $accessToken = $this->createAccessToken($user, $client, $scopes, $deviceCode->selected_profile);

        DB::table('oauth_device_codes')
            ->where('id', $deviceCode->id)
            ->update(['revoked' => true]);

        Log::channel('ygg')->info("Device flow completed for user [{$user->uid}]");

        return response()->json($this->buildTokenResponse(
            $accessToken,
            $user,
            $client,
            $scopes,
            $deviceCode->selected_profile
        ));
    }

    protected function handleRefreshToken(Request $request): JsonResponse
    {
        $validation = Validator::make($request->all(), [
            'grant_type' => ['required', 'in:refresh_token'],
            'refresh_token' => ['required', 'string'],
            'client_id' => ['required', 'string'],
        ]);

        if ($validation->fails()) {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'Missing required parameters',
            ], Response::HTTP_BAD_REQUEST);
        }

        $client = Client::where('id', $request->input('client_id'))->first();
        if (!$client) {
            return response()->json([
                'error' => 'invalid_client',
                'error_description' => 'Unknown client',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $refreshTokenRecord = DB::table('oauth_refresh_tokens')
            ->where('id', $request->input('refresh_token'))
            ->first();

        if (!$refreshTokenRecord) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Invalid refresh token',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($refreshTokenRecord->revoked) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Refresh token has been revoked',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($refreshTokenRecord->expires_at && now()->isAfter($refreshTokenRecord->expires_at)) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Refresh token has expired',
            ], Response::HTTP_BAD_REQUEST);
        }

        $oldAccessToken = DB::table('oauth_access_tokens')
            ->where('id', $refreshTokenRecord->access_token_id)
            ->first();

        if (!$oldAccessToken || $oldAccessToken->revoked) {
            DB::table('oauth_refresh_tokens')
                ->where('id', $refreshTokenRecord->id)
                ->update(['revoked' => true]);

            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'Associated access token is invalid',
            ], Response::HTTP_BAD_REQUEST);
        }

        $user = User::find($oldAccessToken->user_id);
        if (!$user || $user->permission == User::BANNED) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => 'User not found or banned',
            ], Response::HTTP_BAD_REQUEST);
        }

        $selectedProfile = $refreshTokenRecord->selected_profile ?? null;
        $oldScopes = !empty($oldAccessToken->scopes) ? json_decode($oldAccessToken->scopes, true) : [];
        $newAccessToken = $this->createAccessToken($user, $client, $oldScopes, $selectedProfile);

        DB::table('oauth_refresh_tokens')
            ->where('id', $refreshTokenRecord->id)
            ->update(['revoked' => true]);

        DB::table('oauth_access_tokens')
            ->where('id', $oldAccessToken->id)
            ->update(['revoked' => true]);

        Log::channel('ygg')->info("Token refreshed for user [{$user->uid}]" . ($selectedProfile ? " with profile [{$selectedProfile}]" : ""));

        return response()->json($this->buildTokenResponse(
            $newAccessToken,
            $user,
            $client,
            $oldScopes,
            $selectedProfile
        ));
    }

    protected function buildTokenResponse($accessToken, User $user, Client $client, array $scopes, ?string $selectedProfileUuid): array
    {
        $response = [
            'token_type' => 'Bearer',
            'expires_in' => config('passport.expiration.access_token', 259200),
            'access_token' => $accessToken->jwt,
        ];

        if (in_array(Scope::OFFLINE_ACCESS, $scopes)) {
            $response['refresh_token'] = $this->createRefreshToken($accessToken, $selectedProfileUuid);
        }

        if (in_array(Scope::OPENID, $scopes)) {
            $oidcService = app(OidcService::class);
            $response['id_token'] = $oidcService->generateIdTokenWithProfile(
                $user,
                $client->id,
                null,
                $accessToken->jwt,
                $selectedProfileUuid
            );
        }

        return $response;
    }

    public function showVerify(Request $request): \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
    {
        $userCode = $request->input('user_code');

        if (!$userCode) {
            return view('YggdrasilStandalone::device-input');
        }

        $deviceCode = DB::table('oauth_device_codes')
            ->where('user_code', strtoupper($userCode))
            ->first();

        if (!$deviceCode) {
            return view('YggdrasilStandalone::device-input', [
                'error' => trans('YggdrasilStandalone::front-end.device.invalid-code'),
            ]);
        }

        if ($deviceCode->revoked) {
            return view('YggdrasilStandalone::device-input', [
                'error' => trans('YggdrasilStandalone::front-end.device.code-used'),
            ]);
        }

        if (now()->isAfter($deviceCode->expires_at)) {
            return view('YggdrasilStandalone::device-input', [
                'error' => trans('YggdrasilStandalone::front-end.device.code-expired'),
            ]);
        }

        if ($deviceCode->user_id !== null) {
            return view('YggdrasilStandalone::device-input', [
                'error' => trans('YggdrasilStandalone::front-end.device.code-used'),
            ]);
        }

        $client = Client::find($deviceCode->client_id);

        return view('YggdrasilStandalone::device-confirm', [
            'user_code' => $deviceCode->user_code,
            'device_code_id' => $deviceCode->id,
            'client_name' => $client?->name ?? 'Unknown Application',
            'scopes' => $deviceCode->scopes,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $validation = Validator::make($request->all(), [
            'device_code_id' => ['required', 'string'],
            'action' => ['required', 'in:allow,deny'],
        ]);

        if ($validation->fails()) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid request');
        }

        $user = $request->user();
        $deviceCode = DB::table('oauth_device_codes')
            ->where('id', $request->input('device_code_id'))
            ->first();

        if (!$deviceCode) {
            abort(Response::HTTP_NOT_FOUND, 'Device code not found');
        }

        if ($request->input('action') === 'deny') {
            DB::table('oauth_device_codes')
                ->where('id', $deviceCode->id)
                ->update(['revoked' => true]);

            Log::channel('ygg')->info("Device flow denied by user [{$user->uid}]");

            return redirect()->route('oauth.device.result', ['status' => 'denied']);
        }

        $scopes = explode(' ', $deviceCode->scopes);
        $needsProfileSelect = in_array(Scope::PROFILE_SELECT, $scopes);

        if ($needsProfileSelect) {
            $availableProfiles = Profile::getAvailableProfiles($user);

            if (empty($availableProfiles)) {
                DB::table('oauth_device_codes')
                    ->where('id', $deviceCode->id)
                    ->update(['revoked' => true]);

                return redirect()->route('oauth.device.result', ['status' => 'no_profiles']);
            }

            if (count($availableProfiles) === 1) {
                DB::table('oauth_device_codes')
                    ->where('id', $deviceCode->id)
                    ->update([
                        'user_id' => $user->uid,
                        'selected_profile' => $availableProfiles[0]['id'],
                    ]);

                Log::channel('ygg')->info("Device flow approved for user [{$user->uid}] with profile [{$availableProfiles[0]['id']}]");

                return redirect()->route('oauth.device.result', ['status' => 'success']);
            }

            return redirect()->route('oauth.device.select-profile', [
                'device_code_id' => $deviceCode->id,
            ]);
        }

        DB::table('oauth_device_codes')
            ->where('id', $deviceCode->id)
            ->update(['user_id' => $user->uid]);

        Log::channel('ygg')->info("Device flow approved for user [{$user->uid}]");

        return redirect()->route('oauth.device.result', ['status' => 'success']);
    }

    public function showSelectProfile(Request $request): \Illuminate\Contracts\View\View
    {
        $user = $request->user();
        $deviceCode = DB::table('oauth_device_codes')
            ->where('id', $request->input('device_code_id'))
            ->first();

        if (!$deviceCode) {
            abort(Response::HTTP_NOT_FOUND, 'Device code not found');
        }

        $availableProfiles = Profile::getAvailableProfiles($user);

        return view('YggdrasilStandalone::device-select-profile', [
            'device_code_id' => $deviceCode->id,
            'availableProfiles' => $availableProfiles,
        ]);
    }

    public function selectProfile(Request $request): RedirectResponse
    {
        $validation = Validator::make($request->all(), [
            'device_code_id' => ['required', 'string'],
            'selectedProfile' => ['required', 'string'],
        ]);

        if ($validation->fails()) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid request');
        }

        $user = $request->user();
        $deviceCode = DB::table('oauth_device_codes')
            ->where('id', $request->input('device_code_id'))
            ->first();

        if (!$deviceCode) {
            abort(Response::HTTP_NOT_FOUND, 'Device code not found');
        }

        $selectedProfile = $request->input('selectedProfile');
        $uuid = UUID::where('uuid', $selectedProfile)->first();

        if (!$uuid || $uuid->player->uid != $user->uid) {
            abort(Response::HTTP_FORBIDDEN, 'Invalid profile');
        }

        DB::table('oauth_device_codes')
            ->where('id', $deviceCode->id)
            ->update([
                'user_id' => $user->uid,
                'selected_profile' => $selectedProfile,
            ]);

        Log::channel('ygg')->info("Device flow: profile [{$selectedProfile}] selected for user [{$user->uid}]");

        return redirect()->route('oauth.device.result', ['status' => 'success']);
    }

    public function result(Request $request): \Illuminate\Contracts\View\View
    {
        return view('YggdrasilStandalone::device-result', [
            'status' => $request->input('status', 'success'),
        ]);
    }

    protected function generateUserCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxAttempts = 10;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $code = '';
            for ($i = 0; $i < $this->userCodeLength; $i++) {
                if ($i > 0 && $i % 4 === 0) {
                    $code .= '-';
                }
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }

            if (!DB::table('oauth_device_codes')->where('user_code', $code)->exists()) {
                return $code;
            }
        }

        return $code . '-' . Str::random(4);
    }

    protected function generateDeviceCode(): string
    {
        $maxAttempts = 10;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $code = Str::random(64);

            if (!DB::table('oauth_device_codes')->where('device_code', $code)->exists()) {
                return $code;
            }
        }

        return Str::random(64);
    }

    protected function createAccessToken(User $user, Client $client, array $scopes, ?string $selectedProfile = null)
    {
        $accessToken = \YggdrasilStandalone\Models\AccessToken::create($user, $scopes);

        if ($selectedProfile) {
            $accessToken = $accessToken->refresh($selectedProfile);
        }

        Log::channel('ygg')->info("Access token created for user [{$user->uid}] via device flow" . ($selectedProfile ? " with profile [{$selectedProfile}]" : ""));

        return $accessToken;
    }

    protected function createRefreshToken($accessToken, ?string $selectedProfile = null): string
    {
        $refreshToken = Str::random(64);

        DB::table('oauth_refresh_tokens')->insert([
            'id' => $refreshToken,
            'access_token_id' => $accessToken->id,
            'revoked' => false,
            'expires_at' => now()->addSeconds(config('passport.expiration.refresh_token', 604800)),
            'selected_profile' => $selectedProfile,
        ]);

        return $refreshToken;
    }
}
