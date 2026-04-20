<?php

namespace Yggdrasil\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ServerApplication extends Model
{
    protected $table = 'server_applications';

    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'server_id',
        'user_id',
        'status',
        'reviewed_by',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'user_id' => 'integer',
        'reviewed_by' => 'integer',
        'reviewed_at' => 'datetime',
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

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'uid');
    }

    public function isPending()
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved()
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected()
    {
        return $this->status === self::STATUS_REJECTED;
    }
}
