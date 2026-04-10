<?php

namespace LittleSkin\YggdrasilStandalone\Controllers;

use Defuse\Crypto\Crypto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\TokenRepository;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\AccessDeniedException;
use LittleSkin\YggdrasilStandalone\Exceptions\OAuth\InvalidRequestException;
use LittleSkin\YggdrasilStandalone\Models\Profile;
use LittleSkin\YggdrasilStandalone\Models\User;
use LittleSkin\YggdrasilStandalone\Models\UUID;
use LittleSkin\YggdrasilStandalone\Scope;

class AuthorizationController extends Controller
{
    public function __construct(
        protected TokenRepository $tokenRepository
    ) {
    }

    public function authorize(Request $request): RedirectResponse
    {
        $validation = Validator::make($request->all(), [
            'client_id' => ['required', 'string'],
            'redirect_uri' => ['required', 'string'],
            'response_type' => ['required', 'in:code'],
            'scope' => ['nullable', 'string'],
            'state' => ['nullable', 'string'],
        ]);

        if ($validation->fails()) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid request parameters');
        }

        $user = $request->user();
        $client = Client::where('id', $request->input('client_id'))->first();

        if (!$client) {
            abort(Response::HTTP_NOT_FOUND, 'Client not found');
        }

        $redirectUri = $request->input('redirect_uri');
        if (!$this->validateRedirectUri($client, $redirectUri)) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid redirect_uri');
        }

        $scopes = explode(' ', $request->input('scope', ''));
        $needsProfileSelect = in_array(Scope::PROFILE_SELECT, $scopes);

        if ($needsProfileSelect) {
            $availableProfiles = Profile::getAvailableProfiles($user);

            if (empty($availableProfiles)) {
                $exception = new AccessDeniedException(trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.access-denied'));
                return $this->buildRedirectResponse($redirectUri, null, $request->input('state'), http_build_query($exception->toArray()));
            }

            if (count($availableProfiles) === 1) {
                $encryptedCode = $this->createEncryptedAuthCode($user, $client, $scopes);
                $authCode = AuthCode::where('id', $this->decryptAuthCodeId($encryptedCode))->first();
                $this->associateProfileWithAuthCode($authCode->id, $availableProfiles[0]['id']);
                return $this->buildRedirectResponse($redirectUri, $encryptedCode, $request->input('state'));
            }

            return redirect()->route('yggc.select-profile', [
                'client_id' => $client->id,
                'redirect_uri' => $redirectUri,
                'scope' => $request->input('scope'),
                'state' => $request->input('state'),
            ]);
        }

        $encryptedCode = $this->createEncryptedAuthCode($user, $client, $scopes);
        return $this->buildRedirectResponse($redirectUri, $encryptedCode, $request->input('state'));
    }

    public function showSelectProfile(Request $request): \Illuminate\Contracts\View\View
    {
        $user = $request->user();
        $client = Client::where('id', $request->input('client_id'))->first();

        if (!$client) {
            abort(Response::HTTP_NOT_FOUND, 'Client not found');
        }

        $availableProfiles = Profile::getAvailableProfiles($user);

        return view('LittleSkin\YggdrasilStandalone::select-profile-direct', [
            'name' => $client->name,
            'client_id' => $client->id,
            'redirect_uri' => $request->input('redirect_uri'),
            'scope' => $request->input('scope'),
            'state' => $request->input('state'),
            'availableProfiles' => $availableProfiles,
        ]);
    }

    public function selectProfile(Request $request): RedirectResponse
    {
        $validation = Validator::make($request->all(), [
            'client_id' => ['required', 'string'],
            'redirect_uri' => ['required', 'string'],
            'scope' => ['required', 'string'],
            'state' => ['required', 'string'],
            'selectedProfile' => ['required', 'string'],
        ]);

        if ($validation->fails()) {
            abort(Response::HTTP_FORBIDDEN, trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.callback-request-invalid'));
        }

        try {
            $user = $request->user();
            $client = Client::where('id', $request->input('client_id'))->first();

            if (!$client) {
                throw new InvalidRequestException(trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.authorization-code-invalid'));
            }

            $redirectUri = $request->input('redirect_uri');
            if (!$this->validateRedirectUri($client, $redirectUri)) {
                throw new InvalidRequestException(trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.authorization-code-invalid'));
            }

            $selectedProfile = $request->input('selectedProfile');
            $uuid = UUID::where('uuid', $selectedProfile)->first();

            if (empty($uuid) || $uuid->player->uid != $user->uid) {
                throw new InvalidRequestException(trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.authorization-code-invalid'));
            }

            $scopes = explode(' ', $request->input('scope'));
            $encryptedCode = $this->createEncryptedAuthCode($user, $client, $scopes);
            $authCode = AuthCode::where('id', $this->decryptAuthCodeId($encryptedCode))->first();
            $this->associateProfileWithAuthCode($authCode->id, $selectedProfile);

            return $this->buildRedirectResponse(
                $redirectUri,
                $encryptedCode,
                $request->input('state')
            );
        } catch (InvalidRequestException $e) {
            return $this->buildRedirectResponse(
                $request->input('redirect_uri'),
                null,
                $request->input('state'),
                http_build_query($e->toArray())
            );
        }
    }

    public function cancel(Request $request): RedirectResponse
    {
        $validation = Validator::make($request->all(), [
            'redirect_uri' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        if ($validation->fails()) {
            abort(Response::HTTP_FORBIDDEN, trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.callback-request-invalid'));
        }

        $exception = new AccessDeniedException(trans('LittleSkin\\YggdrasilStandalone::exceptions.yggc.access-denied'));

        return $this->buildRedirectResponse(
            $request->input('redirect_uri'),
            null,
            $request->input('state'),
            http_build_query($exception->toArray())
        );
    }

    protected function validateRedirectUri(Client $client, string $redirectUri): bool
    {
        $allowedRedirectUris = explode(',', $client->redirect);
        foreach ($allowedRedirectUris as $allowedUri) {
            if (trim($allowedUri) === $redirectUri) {
                return true;
            }
        }
        return false;
    }

    protected function createEncryptedAuthCode($user, $client, array $scopes): string
    {
        $authCode = new AuthCode();
        $authCode->user_id = $user->uid;
        $authCode->client_id = $client->id;
        $authCode->scopes = json_encode($scopes);
        $authCode->revoked = false;
        $authCode->expires_at = now()->addSeconds(Passport::authCodeTTL()->totalSeconds);
        $authCode->save();

        $payload = json_encode([
            'auth_code_id' => $authCode->id,
        ]);

        $encryptedCode = Crypto::encryptWithPassword($payload, Crypt::getKey());

        Log::channel('ygg')->info("Auth code [{$authCode->id}] created for user [{$user->uid}]");

        return $encryptedCode;
    }

    protected function decryptAuthCodeId(string $encryptedCode): string
    {
        $decrypted = json_decode(Crypto::decryptWithPassword($encryptedCode, Crypt::getKey()), true);
        return $decrypted['auth_code_id'];
    }

    protected function associateProfileWithAuthCode(string $codeId, string $profileUuid): void
    {
        DB::table('code_id_to_uuid')->insert([
            'code_id' => $codeId,
            'uuid' => $profileUuid,
        ]);

        Log::channel('ygg')->info("Profile [{$profileUuid}] associated with auth code [{$codeId}]");
    }

    protected function buildRedirectResponse(
        string $redirectUri,
        ?string $code = null,
        ?string $state = null,
        ?string $errorQuery = null
    ): RedirectResponse {
        if ($errorQuery) {
            return redirect()->away("$redirectUri?$errorQuery");
        }

        $query = http_build_query(array_filter([
            'code' => $code,
            'state' => $state,
        ]));

        return redirect()->away("$redirectUri?$query");
    }
}
