<?php

namespace LittleSkin\YggdrasilStandalone\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\ForbiddenOperationException;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\IllegalArgumentException;
use LittleSkin\YggdrasilStandalone\Models\AccessToken;
use LittleSkin\YggdrasilStandalone\Models\Profile;
use LittleSkin\YggdrasilStandalone\Models\User;
use LittleSkin\YggdrasilStandalone\Models\UUID;
use Ramsey\Uuid\Uuid as RamseyUuid;

class AuthController extends Controller
{
    public function authenticate(Request $request): JsonResponse
    {
        $identification = $request->input('username');
        /** @var User */
        $user = auth()->user();
        $uid = $user->uid;

        $clientToken = $request->input('clientToken', RamseyUuid::uuid4()->getHex()->toString());

        $availableProfiles = Profile::getAvailableProfiles($user);

        if (empty($availableProfiles)) {
            Log::channel('ygg')->info("User [$uid] has no available profiles");
            throw new ForbiddenOperationException(trans('LittleSkin\\YggdrasilStandalone::exceptions.user.no-available-profiles'));
        }

        $resp = [
            'accessToken' => '',
            'clientToken' => $clientToken,
        ];

        if ($request->input('requestUser')) {
            $resp['user'] = ['id' => User::getUserUuid($user), 'properties' => []];
        }

        if (count($availableProfiles) === 1) {
            $resp['selectedProfile'] = $availableProfiles[0];
            $resp['availableProfiles'] = [$availableProfiles[0]];
        } elseif (!filter_var($identification, FILTER_VALIDATE_EMAIL)) {
            foreach ($availableProfiles as $profile) {
                if (strcasecmp($profile['name'], $identification) === 0) {
                    $resp['selectedProfile'] = $profile;
                    $resp['availableProfiles'] = [$profile];
                    break;
                }
            }
        } else {
            $resp['availableProfiles'] = $availableProfiles;
        }

        $accessToken = AccessToken::create($user);
        if (!empty($resp['selectedProfile'])) {
            $accessToken = $accessToken->refresh($resp['selectedProfile']['id']);
        }

        $resp['accessToken'] = $accessToken->jwt;
        Log::channel('ygg')->info("New access token [$accessToken->jwt] generated for user [$uid]");

        Log::channel('ygg')->info("User [$uid] authenticated successfully", [compact('availableProfiles')]);

        ygg_log([
            'action' => 'authenticate',
            'email' => $user->email,
            'parameters' => json_encode($request->except('username', 'password')),
        ]);

        return response()->json($resp);
    }

    public function refresh(Request $request): JsonResponse
    {
        $requireProfileInfo = !($request->input('selectedProfile') === null);
        $validation = Validator::make($request->all(), [
            'selectedProfile' => ['nullable'],
            'selectedProfile.id' => [Rule::requiredIf($requireProfileInfo), 'string'],
            'selectedProfile.name' => [Rule::requiredIf($requireProfileInfo), 'string'],
        ]);

        if ($validation->fails()) {
            throw new IllegalArgumentException(trans('LittleSkin\\YggdrasilStandalone::exceptions.illegal'));
        }

        $clientToken = $request->input('clientToken', RamseyUuid::uuid4()->getHex()->toString());

        /** @var User */
        $user = auth()->user();
        $accessTokenToBeRefreshed = $user->yggdrasilToken();

        Log::channel('ygg')->info("Try to refresh access token [$accessTokenToBeRefreshed->jwt] with client token [$clientToken]");
        Log::channel('ygg')->info("The given access token is owned by user [$user->uid]");

        $selectedProfile = $request->input('selectedProfile.id') ?? $accessTokenToBeRefreshed->selectedProfile;

        $newAccessToken = $accessTokenToBeRefreshed->refresh($selectedProfile);
        Log::channel('ygg')->info("New token [$newAccessToken->jwt] generated for user [$user->uid]");

        $accessTokenToBeRefreshed->revoke();
        Log::channel('ygg')->info("The old access token [$accessTokenToBeRefreshed->jwt] is now revoked");

        Log::channel('ygg')->info("Access token refreshed [$accessTokenToBeRefreshed->jwt] => [$newAccessToken->jwt]");

        $profile = [
            'id' => $selectedProfile,
            'name' => UUID::where('uuid', $selectedProfile)->first()->player->name,
        ];

        ygg_log([
            'action' => 'refresh',
            'email' => $user->email,
            'parameters' => json_encode($request->except('accessToken')),
        ]);

        $resp = [
            'accessToken' => $newAccessToken->jwt,
            'clientToken' => $clientToken,
            'selectedProfile' => $profile,
            'availableProfiles' => [$profile],
        ];

        if ($request->input('requestUser')) {
            $resp['user'] = ['id' => User::getUserUuid($user), 'properties' => []];
        }

        return json($resp);
    }

    public function validate(Request $request): Response|JsonResponse
    {
        ygg_log([
            'action' => 'validate',
            'email' => auth()->user()->email,
            'parameters' => json_encode($request->except('accessToken')),
        ]);

        return response()->noContent();
    }

    public function signout(Request $request): Response
    {
        $user = $request->user();
        Log::channel('ygg')->info("User [$user->uid] is try to signout");

        AccessToken::revokeAllForUser($user);

        Log::channel('ygg')->info("User [$user->uid] signed out, all tokens revoked");

        ygg_log([
            'action' => 'signout',
            'email' => $user->email,
        ]);

        return response()->noContent();
    }

    public function invalidate(Request $request): Response
    {
        /** @var User */
        $user = auth()->user();
        $token = $user->yggdrasilToken();
        $jwt = $token->jwt;
        Log::channel('ygg')->info('Try to invalidate an access token', [$jwt]);

        $token->revoke();

        ygg_log([
            'action' => 'invalidate',
            'email' => $token->owner->email,
            'parameters' => json_encode($request->json()->all()),
        ]);

        Log::channel('ygg')->info("Access token [$jwt] was successfully revoked");

        return response()->noContent();
    }
}
