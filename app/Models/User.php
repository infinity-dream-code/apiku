<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'phone',
        'password',
        'phone_verified_at',
        'last_known_latitude',
        'last_known_longitude',
        'last_location_at',
        'last_location_accuracy_m',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'phone_verified_at' => 'datetime',
        'last_location_at' => 'datetime',
        'last_known_latitude' => 'float',
        'last_known_longitude' => 'float',
        'last_location_accuracy_m' => 'float',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(UserLocation::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function safetyConfirmations(): HasMany
    {
        return $this->hasMany(SafetyConfirmation::class);
    }

    public function sosReports(): HasMany
    {
        return $this->hasMany(SosReport::class);
    }

    public function earthquakeNotifications(): HasMany
    {
        return $this->hasMany(EarthquakeNotification::class);
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }
}
