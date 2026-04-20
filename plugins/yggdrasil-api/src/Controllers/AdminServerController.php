<?php

namespace Yggdrasil\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Yggdrasil\Models\Server;
use Yggdrasil\Models\ServerInvite;
use Yggdrasil\Models\ServerMember;

class AdminServerController extends Controller
{
    public function __construct()
    {
        $this->middleware(['web', 'auth', 'role:admin']);
    }

    public function page()
    {
        return view('Yggdrasil::admin-servers');
    }

    public function listServers(Request $request)
    {
        $servers = Server::with(['owner', 'members'])
            ->orderBy('created_at', 'desc')
            ->get();

        return json([
            'servers' => $servers->map(function ($server) {
                return [
                    'id' => $server->id,
                    'name' => $server->name,
                    'description' => $server->description,
                    'join_mode' => $server->join_mode,
                    'owner_id' => $server->owner_id,
                    'owner' => $server->owner,
                    'member_count' => $server->members->count(),
                    'created_at' => $server->created_at,
                ];
            }),
        ]);
    }

    public function showServer(Request $request, $id)
    {
        $server = Server::with(['owner', 'members.user', 'members.bannedByUser'])
            ->findOrFail($id);

        return json([
            'id' => $server->id,
            'name' => $server->name,
            'description' => $server->description,
            'join_mode' => $server->join_mode,
            'require_server_for_join' => $server->require_server_for_join,
            'owner_id' => $server->owner_id,
            'owner' => $server->owner,
            'created_at' => $server->created_at,
            'members' => $server->members->map(function ($member) {
                return [
                    'id' => $member->id,
                    'user_id' => $member->user_id,
                    'user' => $member->user,
                    'role' => $member->role,
                    'status' => $member->status,
                    'ban_reason' => $member->ban_reason,
                    'banned_at' => $member->banned_at,
                    'banned_by' => $member->banned_by,
                    'banned_by_user' => $member->bannedByUser,
                    'joined_at' => $member->joined_at,
                ];
            }),
        ]);
    }

    public function adminRemoveMember(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);

        if ($server->owner_id === $userId) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.cannot_remove_owner')], 400);
        }

        $member = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        $member->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.member_removed')]);
    }

    public function adminBan(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);

        $data = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        if ($server->owner_id === $userId) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.cannot_ban_owner')], 400);
        }

        $member = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        if ($member->isBanned()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.already_banned')], 400);
        }

        $member->update([
            'status' => ServerMember::STATUS_BANNED,
            'ban_reason' => $data['reason'] ?? '',
            'banned_by' => $request->user()->uid,
            'banned_at' => Carbon::now(),
        ]);

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.user_banned')]);
    }

    public function adminUnban(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);

        $member = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        if (!$member->isBanned()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_banned')], 400);
        }

        $member->update([
            'status' => ServerMember::STATUS_NORMAL,
            'ban_reason' => null,
            'banned_by' => null,
            'banned_at' => null,
        ]);

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.user_unbanned')]);
    }

    public function adminDeleteServer(Request $request, $id)
    {
        $server = Server::findOrFail($id);

        ServerMember::where('server_id', $server->id)->delete();
        ServerInvite::where('server_id', $server->id)->delete();
        $server->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.deleted')]);
    }

    public function adminUpdateServer(Request $request, $id)
    {
        $server = Server::findOrFail($id);

        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'join_mode' => 'sometimes|in:free_join,approval_required',
            'require_server_for_join' => 'sometimes|boolean',
        ]);

        $server->update($data);

        return json([
            'code' => 0,
            'message' => trans('Yggdrasil::server.updated'),
            'server' => $server,
        ]);
    }
}
