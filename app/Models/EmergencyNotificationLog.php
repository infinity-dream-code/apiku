<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyNotificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'emergency_contact_id',
        'sos_report_id',
        'safety_confirmation_id',
        'check_in_id',
        'channel',
        'target_phone',
        'message',
        'status',
        'provider_response',
        'attempts',
        'sent_at',
    ];

    protected $casts = [
        'provider_response' => 'array',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emergencyContact(): BelongsTo
    {
        return $this->belongsTo(EmergencyContact::class);
    }

    public function sosReport(): BelongsTo
    {
        return $this->belongsTo(SosReport::class);
    }

    public function safetyConfirmation(): BelongsTo
    {
        return $this->belongsTo(SafetyConfirmation::class);
    }

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }
}
