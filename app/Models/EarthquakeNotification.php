<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EarthquakeNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'earthquake_event_id',
        'user_id',
        'device_token_id',
        'notification_type',
        'match_type',
        'distance_km',
        'title',
        'body',
        'payload',
        'status',
        'provider_message_id',
        'error_message',
        'sent_at',
    ];

    protected $casts = [
        'distance_km' => 'float',
        'payload' => 'array',
        'sent_at' => 'datetime',
    ];

    public function earthquakeEvent(): BelongsTo
    {
        return $this->belongsTo(EarthquakeEvent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(DeviceToken::class);
    }
}
