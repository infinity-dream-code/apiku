<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityRosterEntry extends Model
{
    public const STATUS_LISTED = 'listed';
    public const STATUS_LINKED = 'linked';
    public const STATUS_REMOVED = 'removed';

    protected $fillable = [
        'community_id',
        'nik',
        'name',
        'phone',
        'notes',
        'status',
        'user_id',
    ];

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
