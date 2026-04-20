<?php

namespace Yggdrasil\Controllers;

use App\Models\Player;
use App\Models\User;
use Blessing\Filter;
use Cache;
use DB;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Log;
use Schema;
use Vectorface\Whip\Whip;
use Yggdrasil\Exceptions\ForbiddenOperationException;
use Yggdrasil\Models\Group;
use Yggdrasil\Models\GroupBan;
use Yggdrasil\Models\GroupMember;
use Yggdrasil\Models\Profile;
use Yggdrasil\Models\Token;

class SessionController extends Controller
{
    public function joinServer(Request $request, Filter $filter)
    {
        $accessToken = $request->input('accessToken');
        $selectedProfile = $request->input('selectedProfile');
        $serverId = $request->input('serverId');

        $whip = new Whip();
        $ip = $whip->getValidIpAddress();
        $ip = $filter->apply('client_ip', $ip);

        $session = ['profile' => $selectedProfile, 'ip' => $ip];

        Log::channel('ygg')->info("Player [$selectedProfile] is trying to join server [$serverId] with access token [$accessToken]");

        $result = DB::table('uuid')->where('uuid', $selectedProfile)->first();

        if (!$result) {
            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.uuid', ['profile' => $selectedProfile]));
        }

        /** @var Player */
        $player = Player::where('name', $result->name)->first();

        if (!$player) {
            DB::table('uuid')->where('uuid', $selectedProfile)->delete();

            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.uuid', ['profile' => $selectedProfile]));
        }

        if (!is_null($player->user->locale)) {
            app()->setLocale($player->user->locale);
        }

        $identification = $player->user->email;

        Log::channel('ygg')->info("Player [$selectedProfile]'s name is [$player->name], belongs to user [$identification]");

        $token = Token::find($accessToken);
        if ($token && $token->isValid()) {
            Log::channel('ygg')->info("All access tokens issued for user [$identification] are as listed", [$token]);

            if ($token->accessToken != $accessToken) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.token.invalid'));
            }

            if ($token->profileId != $selectedProfile) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.player.not-matched'));
            }

            if ($player->user->permission == User::BANNED) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.user.banned'));
            }

            Cache::put("yggdrasil-server-$serverId", $session, 120);
        } elseif ($this->mojangVerified($player) && $this->validateMojang($accessToken)) {
            if ($player->user->permission == User::BANNED) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.user.banned'));
            }

            Log::channel('ygg')->info("Player [$player->name] is joining server with Mojang verified account.");
            Cache::put("yggdrasil-server-$serverId", $session, 120);
        } else {
            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.token.missing'));
        }

        Log::channel('ygg')->info("Player [$selectedProfile] successfully joined the server [$serverId]");

        ygg_log([
            'action' => 'join',
            'email' => $player->user->email,
            'name' => $player->name,
            'parameters' => json_encode($request->except('accessToken')),
        ]);

        return response()->noContent();
    }

    public function joinServerWithGroup(Request $request, Filter $filter, $groupId)
    {
        $accessToken = $request->input('accessToken');
        $selectedProfile = $request->input('selectedProfile');
        $serverId = $request->input('serverId');

        $whip = new Whip();
        $ip = $whip->getValidIpAddress();
        $ip = $filter->apply('client_ip', $ip);

        $session = ['profile' => $selectedProfile, 'ip' => $ip, 'group_id' => $groupId];

        Log::channel('ygg')->info("Player [$selectedProfile] is trying to join server [$serverId] with group [$groupId] and access token [$accessToken]");

        $group = Group::find($groupId);
        if (!$group) {
            Log::channel('ygg')->info("Group [$groupId] not found");
            return response()->noContent();
        }

        $result = DB::table('uuid')->where('uuid', $selectedProfile)->first();

        if (!$result) {
            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.uuid', ['profile' => $selectedProfile]));
        }

        /** @var Player */
        $player = Player::where('name', $result->name)->first();

        if (!$player) {
            DB::table('uuid')->where('uuid', $selectedProfile)->delete();

            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.uuid', ['profile' => $selectedProfile]));
        }

        if (!is_null($player->user->locale)) {
            app()->setLocale($player->user->locale);
        }

        $identification = $player->user->email;

        Log::channel('ygg')->info("Player [$selectedProfile]'s name is [$player->name], belongs to user [$identification]");

        $token = Token::find($accessToken);
        if ($token && $token->isValid()) {
            Log::channel('ygg')->info("All access tokens issued for user [$identification] are as listed", [$token]);

            if ($token->accessToken != $accessToken) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.token.invalid'));
            }

            if ($token->profileId != $selectedProfile) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.player.not-matched'));
            }

            if ($player->user->permission == User::BANNED) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.user.banned'));
            }

            Cache::put("yggdrasil-server-$serverId", $session, 120);
        } elseif ($this->mojangVerified($player) && $this->validateMojang($accessToken)) {
            if ($player->user->permission == User::BANNED) {
                throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.user.banned'));
            }

            Log::channel('ygg')->info("Player [$player->name] is joining server with Mojang verified account.");
            Cache::put("yggdrasil-server-$serverId", $session, 120);
        } else {
            throw new ForbiddenOperationException(trans('Yggdrasil::exceptions.token.missing'));
        }

        Log::channel('ygg')->info("Player [$selectedProfile] successfully joined the server [$serverId] with group [$groupId]");

        ygg_log([
            'action' => 'join',
            'email' => $player->user->email,
            'name' => $player->name,
            'parameters' => json_encode(array_merge($request->except('accessToken'), ['group_id' => $groupId])),
        ]);

        return response()->noContent();
    }

    public function hasJoinedServer(Request $request)
    {
        $name = $request->input('username');
        $serverId = $request->input('serverId');
        $ip = $request->input('ip');

        Log::channel('ygg')->info("Checking if player [$name] has joined the server [$serverId] with IP [$ip]");

        $session = Cache::get("yggdrasil-server-$serverId");
        if ($session) {
            $profile = Profile::createFromUuid($session['profile']);

            if ($ip && $ip !== $session['ip']) {
                return response()->noContent();
            }

            if ($name === $profile->name) {
                Log::channel('ygg')->info("Player [$name] was in the server [$serverId]");

                $response = $profile->serialize(false);
                Log::channel('ygg')->info("Returning player [$name]'s profile", [$response]);

                ygg_log(array_merge([
                    'action' => 'has_joined',
                    'email' => $profile->player->user->email,
                    'name' => $profile->player->name,
                    'parameters' => json_encode($request->except('username')),
                ], $ip ? compact('ip') : []));

                return response()->json()->setContent($response);
            }
        }
        if (option('ygg_enable_mojang')) {
            $response = Http::get('https://sessionserver.mojang.com/session/minecraft/hasJoined', [
                'serverId' => $serverId,
                'username' => $name,
                'ip' => $ip
            ]);
            if ($response->status() == 200) {
                $data = $response->json();

                $privateKey = openssl_pkey_get_private(option('ygg_private_key'));
                if ($privateKey) {
                    foreach ($data['properties'] as &$property) {
                        if ($property['name'] === 'textures') {
                            openssl_sign($property['value'], $signature, $privateKey);
                            $property['signature'] = base64_encode($signature);
                        }
                    }
                    unset($property);
                }

                Log::channel('ygg')->info("Returning player [$name]'s profile from Mojang", [$data]);
                return $data;
            }
        }

        Log::channel('ygg')->info("Player [$name] was not in the server [$serverId]");

        return response()->noContent();
    }

    public function hasJoinedServerWithGroup(Request $request, $groupId)
    {
        $name = $request->input('username');
        $serverId = $request->input('serverId');
        $ip = $request->input('ip');

        Log::channel('ygg')->info("Checking if player [$name] has joined the server [$serverId] with group [$groupId] and IP [$ip]");

        $group = Group::find($groupId);
        if (!$group) {
            Log::channel('ygg')->info("Group [$groupId] not found");
            return response()->noContent();
        }

        $session = Cache::get("yggdrasil-server-$serverId");
        if ($session) {
            $profile = Profile::createFromUuid($session['profile']);

            if ($ip && $ip !== $session['ip']) {
                return response()->noContent();
            }

            if ($name === $profile->name) {
                $userId = $profile->player->user->uid;

                if ($group->require_group_for_server) {
                    $isMember = GroupMember::where('group_id', $groupId)
                        ->where('user_id', $userId)
                        ->where('status', GroupMember::STATUS_NORMAL)
                        ->exists();

                    if (!$isMember) {
                        Log::channel('ygg')->info("Player [$name] is not a member of group [$groupId]");
                        return response()->noContent();
                    }

                    $isBanned = GroupBan::where('group_id', $groupId)
                        ->where('user_id', $userId)
                        ->exists();

                    if ($isBanned) {
                        Log::channel('ygg')->info("Player [$name] is banned in group [$groupId]");
                        return response()->noContent();
                    }
                }

                Log::channel('ygg')->info("Player [$name] was in the server [$serverId] with group [$groupId]");

                $response = $profile->serialize(false);
                Log::channel('ygg')->info("Returning player [$name]'s profile", [$response]);

                ygg_log(array_merge([
                    'action' => 'has_joined',
                    'email' => $profile->player->user->email,
                    'name' => $profile->player->name,
                    'parameters' => json_encode(array_merge($request->except('username'), ['group_id' => $groupId])),
                ], $ip ? compact('ip') : []));

                return response()->json()->setContent($response);
            }
        }

        Log::channel('ygg')->info("Player [$name] was not in the server [$serverId]");

        return response()->noContent();
    }

    protected function mojangVerified($player)
    {
        if (!Schema::hasTable('mojang_verifications')) {
            return false;
        }

        return DB::table('mojang_verifications')->where('user_id', $player->uid)->exists();
    }

    protected function validateMojang($accessToken)
    {
        try {
            $response = Http::post('https://authserver.mojang.com/validate', [
                'accessToken' => $accessToken,
            ]);

            return $response->status() === 204;
        } catch (\Exception $e) {
            return false;
        }
    }
}
