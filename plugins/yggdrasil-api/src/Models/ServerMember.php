<?php

namespace Yggdrasil\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ServerMember extends Model
{
    protected $table = 'server_members';

    const STATUS_NORMAL = 'normal';
    const STATUS_BANNED = 'banned';

    const ROLE_OWNER = 'owner';
    const ROLE_ADMIN = 'admin';
    const ROLE_MEMBER = 'member';

    protected $fillable = [
        'server_id',
        'user_id',
        'role',
        'status',
        'ban_reason',
        'banned_by',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'user_id' => 'integer',
        'banned_by' => 'integer',
        'banned_at' => 'datetime',
    ];

    public $timestamps = false;

    public function server()
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'uid');
    }

    public function bannedByUser()
    {
        return $this->belongsTo(User::class, 'banned_by', 'uid');
    }

    public function isOwner()
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isAdmin()
    {
        return $this->role === self::ROLE_ADMIN || $this->role === self::ROLE_OWNER;
    }

    public function isMember()
    {
        return $this->role === self::ROLE_MEMBER;
    }

    public function canManageMembers()
    {
        return $this->role === self::ROLE_ADMIN || $this->role === self::ROLE_OWNER;
    }

    public function canManageAdmins()
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function canDissolveServer()
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isBanned()
    {
        return $this->status === self::STATUS_BANNED;
    }

    public function isNormal()
    {
        return $this->status === self::STATUS_NORMAL;
    }
}
