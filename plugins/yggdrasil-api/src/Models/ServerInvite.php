<?php

namespace Yggdrasil\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ServerInvite extends Model
{
    protected $table = 'server_invites';

    protected $fillable = [
        'server_id',
        'code',
        'created_by',
        'expires_at',
        'max_uses',
        'used_count',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'created_by' => 'integer',
        'expires_at' => 'datetime',
        'max_uses' => 'integer',
        'used_count' => 'integer',
    ];

    public $timestamps = false;

    public function server()
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'uid');
    }

    public function isExpired()
    {
        if ($this->expires_at === null) {
            return false;
        }
        return $this->expires_at->isPast();
    }

    public function isExhausted()
    {
        if ($this->max_uses === null) {
            return false;
        }
        return $this->used_count >= $this->max_uses;
    }

    public function isValid()
    {
        return !$this->isExpired() && !$this->isExhausted();
    }

    public static function generateCode()
    {
        return Str::random(16);
    }
}
