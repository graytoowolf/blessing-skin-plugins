<?php

namespace Yggdrasil\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Server extends Model
{
    protected $table = 'servers';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'description',
        'join_mode',
        'owner_id',
        'require_server_for_join',
    ];

    protected $casts = [
        'owner_id' => 'integer',
        'require_server_for_join' => 'boolean',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id', 'uid');
    }

    public function members()
    {
        return $this->hasMany(ServerMember::class, 'server_id');
    }

    public function normalMembers()
    {
        return $this->members()->where('status', ServerMember::STATUS_NORMAL);
    }

    public function bannedMembers()
    {
        return $this->members()->where('status', ServerMember::STATUS_BANNED);
    }

    public function invites()
    {
        return $this->hasMany(ServerInvite::class, 'server_id');
    }

    public function applications()
    {
        return $this->hasMany(ServerApplication::class, 'server_id');
    }

    public function isMember($userId)
    {
        return $this->members()->where('user_id', $userId)->exists();
    }

    public function isBanned($userId)
    {
        return $this->members()
            ->where('user_id', $userId)
            ->where('status', ServerMember::STATUS_BANNED)
            ->exists();
    }

    public function isOwner($userId)
    {
        return $this->members()
            ->where('user_id', $userId)
            ->where('role', ServerMember::ROLE_OWNER)
            ->exists();
    }

    public function isAdmin($userId)
    {
        return $this->members()
            ->where('user_id', $userId)
            ->whereIn('role', [ServerMember::ROLE_OWNER, ServerMember::ROLE_ADMIN])
            ->exists();
    }

    public function canManageMembers($userId)
    {
        return $this->isAdmin($userId);
    }

    public function canManageAdmins($userId)
    {
        return $this->isOwner($userId);
    }

    public function canDissolve($userId)
    {
        return $this->isOwner($userId);
    }

    public function getMember($userId)
    {
        return $this->members()->where('user_id', $userId)->first();
    }
}
