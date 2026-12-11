<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SosReport extends Model
{
    use HasFactory;

    public const STATUS_RECEIVED = 'received';
    public const STATUS_NOTIFYING = 'notifying';
    public const STATUS_NOTIFIED = 'notified';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'user_id',
        'earthquake_event_id',
        'trigger_type',
        'status',
        'latitude',
        'longitude',
        'location_accuracy_m',
        'location_updated_at',
        'message',
        'reported_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'location_accuracy_m' => 'float',
        'location_updated_at' => 'datetime',
        'reported_at' => 'datetime',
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
