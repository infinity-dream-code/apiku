<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EarthquakeSourceHealth extends Model
{
    protected $table = 'earthquake_source_health';

    protected $fillable = [
        'source_key',
        'status',
        'last_polled_at',
        'last_success_at',
        'last_failure_at',
        'last_data_at',
        'last_http_status',
        'last_latency_ms',
        'last_event_count',
        'consecutive_failures',
        'events_found_total',
        'duplicates_total',
        'unmatched_total',
        'last_error',
    ];

    protected $casts = [
        'last_polled_at' => 'datetime',
        'last_success_at' => 'datetime',
        'last_failure_at' => 'datetime',
        'last_data_at' => 'datetime',
        'last_http_status' => 'integer',
        'last_latency_ms' => 'integer',
        'last_event_count' => 'integer',
        'consecutive_failures' => 'integer',
        'events_found_total' => 'integer',
        'duplicates_total' => 'integer',
        'unmatched_total' => 'integer',
    ];
}
