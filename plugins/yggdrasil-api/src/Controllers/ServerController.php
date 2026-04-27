<?php

namespace Yggdrasil\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Yggdrasil\Models\Server;
use Yggdrasil\Models\ServerApplication;
use Yggdrasil\Models\ServerInvite;
use Yggdrasil\Models\ServerMember;

class ServerController extends Controller
{
    public function __construct()
    {
        $this->middleware(['web', 'auth']);
    }

    public function page()
    {
        return view('Yggdrasil::servers');
    }

    public function managePage($id)
    {
        $server = Server::findOrFail($id);
        $user = auth()->user();

        if (!$server->isAdmin($user->uid) && !$user->isAdmin()) {
            abort(403, trans('Yggdrasil::server.no_permission'));
        }

        return view('Yggdrasil::server-manage', ['server' => $server]);
    }

    public function invitePage($code)
    {
        $invite = ServerInvite::where('code', $code)->with('server.owner')->first();

        if (!$invite) {
            return view('Yggdrasil::invite-error', [
                'error' => trans('Yggdrasil::server.invite_not_found'),
            ]);
        }

        if (!$invite->isValid()) {
            return view('Yggdrasil::invite-error', [
                'error' => trans('Yggdrasil::server.invite_expired'),
                'server' => $invite->server,
            ]);
        }

        $server = $invite->server;
        $user = auth()->user();

        if ($server->isBanned($user->uid)) {
            return view('Yggdrasil::invite-error', [
                'error' => trans('Yggdrasil::server.you_are_banned'),
                'server' => $server,
            ]);
        }

        if ($server->isMember($user->uid)) {
            return redirect('/user/servers')->with('msg', trans('Yggdrasil::server.already_member'));
        }

        ServerMember::create([
            'server_id' => $server->id,
            'user_id' => $user->uid,
            'role' => 'member',
            'status' => ServerMember::STATUS_NORMAL,
        ]);

        $invite->increment('used_count');

        return redirect('/user/servers')->with('msg', trans('Yggdrasil::server.joined_via_link'));
    }

    public function list(Request $request)
    {
        $user = $request->user();

        $servers = Server::whereHas('members', function ($query) use ($user) {
            $query->where('user_id', $user->uid);
        })->with(['members.user'])->get();

        return json([
            'servers' => $servers->map(function ($server) use ($user) {
                $member = $server->members->firstWhere('user_id', $user->uid);
                return [
                    'id' => $server->id,
                    'name' => $server->name,
                    'description' => $server->description,
                    'join_mode' => $server->join_mode,
                    'owner_id' => $server->owner_id,
                    'created_at' => $server->created_at,
                    'role' => $member ? $member->role : 'member',
                    'member_count' => $server->members->count(),
                ];
            }),
        ]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'join_mode' => 'in:free_join,approval_required',
        ]);

        $user = $request->user();

        $server = Server::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'join_mode' => $data['join_mode'] ?? 'free_join',
            'owner_id' => $user->uid,
        ]);

        ServerMember::create([
            'server_id' => $server->id,
            'user_id' => $user->uid,
            'role' => ServerMember::ROLE_OWNER,
            'status' => ServerMember::STATUS_NORMAL,
        ]);

        return json([
            'code' => 0,
            'message' => trans('Yggdrasil::server.created'),
            'server' => $server,
        ]);
    }

    public function show(Request $request, $id)
    {
        $server = Server::with(['members.user', 'owner'])->findOrFail($id);

        $user = $request->user();
        $member = $server->members->firstWhere('user_id', $user->uid);

        return json([
            'id' => $server->id,
            'name' => $server->name,
            'description' => $server->description,
            'join_mode' => $server->join_mode,
            'owner_id' => $server->owner_id,
            'owner' => $server->owner,
            'created_at' => $server->created_at,
            'is_member' => (bool) $member,
            'role' => $member ? $member->role : null,
            'member_count' => $server->members->count(),
        ]);
    }

    public function join(Request $request)
    {
        $data = $request->validate([
            'server_id' => 'required_without:invite_code|integer|exists:servers,id',
            'invite_code' => 'required_without:server_id|string|exists:server_invites,code',
        ]);

        $user = $request->user();

        if (isset($data['invite_code'])) {
            return $this->joinByInviteCode($user, $data['invite_code']);
        }

        return $this->joinByServerId($user, $data['server_id']);
    }

    protected function joinByInviteCode(User $user, string $code)
    {
        $invite = ServerInvite::where('code', $code)->first();

        if (!$invite) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.invite_not_found')], 404);
        }

        if (!$invite->isValid()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.invite_expired')], 400);
        }

        $server = $invite->server;

        if ($server->isBanned($user->uid)) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.you_are_banned')], 403);
        }

        if ($server->isMember($user->uid)) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.already_member')], 400);
        }

        ServerMember::create([
            'server_id' => $server->id,
            'user_id' => $user->uid,
            'role' => 'member',
            'status' => ServerMember::STATUS_NORMAL,
        ]);

        $invite->increment('used_count');

        return json([
            'code' => 0,
            'message' => trans('Yggdrasil::server.joined'),
            'server' => $server,
        ]);
    }

    protected function joinByServerId(User $user, int $serverId)
    {
        $server = Server::findOrFail($serverId);

        if ($server->isBanned($user->uid)) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.you_are_banned')], 403);
        }

        if ($server->isMember($user->uid)) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.already_member')], 400);
        }

        if ($server->join_mode === 'approval_required') {
            $existingApplication = ServerApplication::where('server_id', $server->id)
                ->where('user_id', $user->uid)
                ->where('status', ServerApplication::STATUS_PENDING)
                ->first();

            if ($existingApplication) {
                return json(['code' => 1, 'message' => trans('Yggdrasil::server.application_pending')], 400);
            }

            ServerApplication::create([
                'server_id' => $server->id,
                'user_id' => $user->uid,
                'status' => ServerApplication::STATUS_PENDING,
            ]);

            return json([
                'code' => 0,
                'message' => trans('Yggdrasil::server.application_submitted'),
            ]);
        }

        ServerMember::create([
            'server_id' => $server->id,
            'user_id' => $user->uid,
            'role' => 'member',
            'status' => ServerMember::STATUS_NORMAL,
        ]);

        return json([
            'code' => 0,
            'message' => trans('Yggdrasil::server.joined'),
            'server' => $server,
        ]);
    }

    public function leave(Request $request, $id)
    {
        $server = Server::findOrFail($id);
        $user = $request->user();

        $member = ServerMember::where('server_id', $server->id)
            ->where('user_id', $user->uid)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 400);
        }

        if ($member->isOwner()) {
            ServerMember::where('server_id', $server->id)->delete();
            ServerInvite::where('server_id', $server->id)->delete();
            ServerApplication::where('server_id', $server->id)->delete();
            $server->delete();

            return json(['code' => 0, 'message' => trans('Yggdrasil::server.deleted')]);
        }

        $member->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.left')]);
    }

    public function update(Request $request, $id)
    {
        $server = Server::findOrFail($id);
        $user = $request->user();

        if (!$server->isAdmin($user->uid) && !$user->isAdmin()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.no_permission')], 403);
        }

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

    public function delete(Request $request, $id)
    {
        $server = Server::findOrFail($id);
        $user = $request->user();

        if (!$server->isOwner($user->uid) && !$user->isAdmin()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.no_permission')], 403);
        }

        ServerMember::where('server_id', $server->id)->delete();
        ServerInvite::where('server_id', $server->id)->delete();
        ServerApplication::where('server_id', $server->id)->delete();
        $server->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.deleted')]);
    }
}
