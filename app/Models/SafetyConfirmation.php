<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SafetyConfirmation extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'BELUM_MERESPONS';
    public const STATUS_SAFE = 'AMAN';
    public const STATUS_NEED_HELP = 'BUTUH_BANTUAN';

    protected $fillable = [
        'user_id',
        'earthquake_event_id',
        'status',
        'latitude',
        'longitude',
        'note',
        'responded_at',
        'emergency_notified_at',
        'no_response_notified_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'responded_at' => 'datetime',
        'emergency_notified_at' => 'datetime',
        'no_response_notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function earthquakeEvent(): BelongsTo
    {
        return $this->belongsTo(EarthquakeEvent::class);
    }

    public function emergencyNotificationLogs(): HasMany
    {
        return $this->hasMany(EmergencyNotificationLog::class);
    }
}
