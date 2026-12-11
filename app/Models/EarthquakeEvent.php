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
}
