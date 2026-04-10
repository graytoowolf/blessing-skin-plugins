<?php

namespace LittleSkin\YggdrasilStandalone\Controllers;

use Illuminate\Routing\Controller;
use LittleSkin\YggdrasilStandalone\Models\Profile;
use LittleSkin\YggdrasilStandalone\Models\User;
use LittleSkin\YggdrasilStandalone\Scope;

class OIDCController extends Controller
{
    public function getUserInfo()
    {
        /** @var User */
        $user = auth()->user();

        $resp = [
            'sub' => strval($user->uid),
        ];

        if ($user->tokenCan(Scope::PROFILE)) {
            $resp['nickname'] = $user->nickname;
            $resp['picture'] = url('avatar/user', $user->uid);
        }

        if ($user->tokenCan(Scope::EMAIL)) {
            $resp['email'] = $user->email;
            $resp['email_verified'] = true;
        }

        if ($user->tokenCan(Scope::PROFILE_SELECT)) {
            $profile = Profile::createFromUuid($user->yggdrasilToken()->selectedProfile);
            $resp['selectedProfile'] = [
                'id' => $profile->uuid,
                'name' => $profile->name,
            ];
        }

        if ($user->tokenCan(Scope::PROFILE_READ)) {
            $resp['availableProfiles'] = Profile::getAvailableProfiles($user);
        }

        return response()->json($resp);
    }
}
