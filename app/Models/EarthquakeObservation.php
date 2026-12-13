<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EarthquakeObservation extends Model
{
    protected $fillable = [
        'source_key',
        'source_group',
        'source_role',
        'observation_fingerprint',
        'source_event_id',
        'earthquake_event_id',
        'match_status',
        'match_method',
        'occurred_at',
        'fetched_at',
        'latitude',
        'longitude',
        'magnitude',
        'depth_km',
        'region',
        'potency',
        'felt',
        'headline',
        'narrative',
        'shakemap_file',
        'shakemap_url',
        'phase',
        'source_status',
        'data_quality',
        'raw_payload',
        'extra_fields',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'fetched_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'magnitude' => 'float',
        'depth_km' => 'float',
        'raw_payload' => 'array',
        'extra_fields' => 'array',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(EarthquakeEvent::class, 'earthquake_event_id');
    }
}
