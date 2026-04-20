<?php

namespace Yggdrasil\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ServerBan extends Model
{
    protected $table = 'server_bans';

    protected $fillable = [
        'server_id',
        'user_id',
        'reason',
        'banned_by',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'user_id' => 'integer',
        'banned_by' => 'integer',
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

    public function bannedBy()
    {
        return $this->belongsTo(User::class, 'banned_by', 'uid');
    }
}
