<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckIn extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_YES = 'YA';
    public const STATUS_NO = 'TIDAK';
    public const STATUS_SKIPPED = 'SKIPPED';

    protected $fillable = [
        'user_id',
        'question',
        'status',
        'sent_at',
        'warned_at',
        'responded_at',
        'emergency_notified_at',
        'check_in_date',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'warned_at' => 'datetime',
        'responded_at' => 'datetime',
        'emergency_notified_at' => 'datetime',
        'check_in_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emergencyNotificationLogs(): HasMany
    {
        return $this->hasMany(EmergencyNotificationLog::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
