<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EarthquakeEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'fingerprint',
        'bmkg_datetime',
        'latitude',
        'longitude',
        'magnitude',
        'depth_km',
        'region',
        'potency',
        'felt',
        'shakemap_file',
        'shakemap_url',
        'source_feed',
        'raw_payload',
        'alert_status',
        'primary_source_key',
        'data_quality',
        'official_event_ids',
        'narrative',
        'parameter_variants',
        'is_stale',
        'notified_at',
        'parameters_updated_at',
        'first_seen_at',
        'last_updated_at',
    ];

    protected $casts = [
        'bmkg_datetime' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'magnitude' => 'float',
        'depth_km' => 'float',
        'raw_payload' => 'array',
        'official_event_ids' => 'array',
        'parameter_variants' => 'array',
        'is_stale' => 'boolean',
        'notified_at' => 'datetime',
        'parameters_updated_at' => 'datetime',
        'first_seen_at' => 'datetime',
        'last_updated_at' => 'datetime',
    ];

    public function notifications(): HasMany
    {
        return $this->hasMany(EarthquakeNotification::class);
    }

    public function safetyConfirmations(): HasMany
    {
        return $this->hasMany(SafetyConfirmation::class);
    }

    public function sosReports(): HasMany
    {
        return $this->hasMany(SosReport::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(EarthquakeObservation::class);
    }
}
