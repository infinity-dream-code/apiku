<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtpCode extends Model
{
    public const PURPOSE_REGISTER = 'register';

    public const PURPOSE_EMERGENCY_CONTACT = 'emergency_contact';

    public const PURPOSE_LOGIN = 'login';

    protected $fillable = [
        'phone',
        'purpose',
        'code_hash',
        'attempts',
        'expires_at',
        'verified_at',
        'verification_token',
        'token_expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'token_expires_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function tokenIsValid(): bool
    {
        return filled($this->verification_token)
            && $this->token_expires_at !== null
            && $this->token_expires_at->isFuture();
    }
}
