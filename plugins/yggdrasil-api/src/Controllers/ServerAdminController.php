<?php

namespace Yggdrasil\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Yggdrasil\Models\Server;
use Yggdrasil\Models\ServerApplication;
use Yggdrasil\Models\ServerInvite;
use Yggdrasil\Models\ServerMember;

class ServerAdminController extends Controller
{
    public function __construct()
    {
        $this->middleware(['web', 'auth']);
    }

    protected function checkAdminAccess(Server $server, User $user)
    {
        if (!$server->isAdmin($user->uid) && !$user->isAdmin()) {
            abort(403, trans('Yggdrasil::server.no_permission'));
        }
    }

    public function members(Request $request, $serverId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $status = $request->get('status');
        $search = $request->get('search');

        $query = ServerMember::where('server_id', $serverId)->with('user');

        if ($status === 'normal') {
            $query->where('status', ServerMember::STATUS_NORMAL);
        } elseif ($status === 'banned') {
            $query->where('status', ServerMember::STATUS_BANNED);
        }

        if ($search) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('nickname', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('uid', $search);
            });
        }

        $members = $query->get();

        return json([
            'members' => $members->map(function ($member) {
                return [
                    'id' => $member->id,
                    'user_id' => $member->user_id,
                    'user' => $member->user,
                    'role' => $member->role,
                    'status' => $member->status,
                    'ban_reason' => $member->ban_reason,
                    'banned_at' => $member->banned_at,
                    'joined_at' => $member->joined_at,
                ];
            }),
        ]);
    }

    public function removeMember(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $member = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        if ($member->isOwner()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.cannot_remove_owner')], 400);
        }

        $member->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.member_removed')]);
    }

    public function setRole(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);
        $user = $request->user();

        $data = $request->validate([
            'role' => 'required|in:admin,member',
        ]);

        $targetMember = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$targetMember) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        if ($targetMember->isOwner()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.cannot_change_owner_role')], 400);
        }

        if (!$server->isOwner($user->uid) && !$user->isAdmin()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.no_permission_set_admin')], 403);
        }

        $targetMember->update(['role' => $data['role']]);

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.role_updated')]);
    }

    public function ban(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $data = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $member = ServerMember::where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (!$member) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.not_member')], 404);
        }

        if ($member->isOwner()) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.cannot_ban_owner')], 400);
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

    public function unban(Request $request, $serverId, $userId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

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

    public function applications(Request $request, $serverId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $applications = ServerApplication::where('server_id', $serverId)
            ->where('status', ServerApplication::STATUS_PENDING)
            ->with('user')
            ->get();

        return json([
            'applications' => $applications->map(function ($app) {
                return [
                    'id' => $app->id,
                    'user_id' => $app->user_id,
                    'user' => $app->user,
                    'applied_at' => $app->applied_at,
                ];
            }),
        ]);
    }

    public function approveApplication(Request $request, $serverId, $applicationId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $application = ServerApplication::where('server_id', $serverId)
            ->where('id', $applicationId)
            ->where('status', ServerApplication::STATUS_PENDING)
            ->first();

        if (!$application) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.application_not_found')], 404);
        }

        $application->update([
            'status' => ServerApplication::STATUS_APPROVED,
            'reviewed_by' => $request->user()->uid,
            'reviewed_at' => Carbon::now(),
        ]);

        ServerMember::create([
            'server_id' => $serverId,
            'user_id' => $application->user_id,
            'role' => 'member',
            'status' => ServerMember::STATUS_NORMAL,
        ]);

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.application_approved')]);
    }

    public function rejectApplication(Request $request, $serverId, $applicationId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $application = ServerApplication::where('server_id', $serverId)
            ->where('id', $applicationId)
            ->where('status', ServerApplication::STATUS_PENDING)
            ->first();

        if (!$application) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.application_not_found')], 404);
        }

        $application->update([
            'status' => ServerApplication::STATUS_REJECTED,
            'reviewed_by' => $request->user()->uid,
            'reviewed_at' => Carbon::now(),
        ]);

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.application_rejected')]);
    }

    public function invites(Request $request, $serverId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $invites = ServerInvite::where('server_id', $serverId)
            ->with('creator')
            ->get();

        $baseUrl = url('/user/servers/invite');

        return json([
            'invites' => $invites->map(function ($invite) use ($baseUrl) {
                return [
                    'id' => $invite->id,
                    'code' => $invite->code,
                    'invite_url' => $baseUrl.'/'.$invite->code,
                    'created_by' => $invite->created_by,
                    'creator' => $invite->creator,
                    'expires_at' => $invite->expires_at,
                    'max_uses' => $invite->max_uses,
                    'used_count' => $invite->used_count,
                    'is_valid' => $invite->isValid(),
                ];
            }),
        ]);
    }

    public function createInvite(Request $request, $serverId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $data = $request->validate([
            'expires_at' => 'nullable|date|after:now',
            'max_uses' => 'nullable|integer|min:1',
        ]);

        $invite = ServerInvite::create([
            'server_id' => $serverId,
            'code' => ServerInvite::generateCode(),
            'created_by' => $request->user()->uid,
            'expires_at' => $data['expires_at'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'used_count' => 0,
        ]);

        $baseUrl = url('/user/servers/invite');

        return json([
            'code' => 0,
            'message' => trans('Yggdrasil::server.invite_created'),
            'invite' => [
                'id' => $invite->id,
                'code' => $invite->code,
                'invite_url' => $baseUrl.'/'.$invite->code,
                'expires_at' => $invite->expires_at,
                'max_uses' => $invite->max_uses,
            ],
        ]);
    }

    public function deleteInvite(Request $request, $serverId, $inviteId)
    {
        $server = Server::findOrFail($serverId);
        $this->checkAdminAccess($server, $request->user());

        $invite = ServerInvite::where('server_id', $serverId)
            ->where('id', $inviteId)
            ->first();

        if (!$invite) {
            return json(['code' => 1, 'message' => trans('Yggdrasil::server.invite_not_found')], 404);
        }

        $invite->delete();

        return json(['code' => 0, 'message' => trans('Yggdrasil::server.invite_deleted')]);
    }
}
