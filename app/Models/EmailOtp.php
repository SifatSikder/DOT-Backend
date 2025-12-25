<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model as Eloquent;
use Carbon\Carbon;

class EmailOtp extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'email_otps';
    protected $fillable = [
        'user_id',
        'email',
        'otp_code',
        'expires_at',
        'verified_at',
        'attempt_count',
        'ip_address',
        'user_agent',
    ];
    protected $hidden = ['otp_code'];
    public $timestamps = true;
    protected $casts = [
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'attempt_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', '_id');
    }

    public function scopeActive($query)
    {
        return $query->where('expires_at', '>', Carbon::now())->whereNull('verified_at');
    }

    public function isExpired()
    {
        return Carbon::now()->greaterThan($this->expires_at);
    }

    public function markAsVerified()
    {
        $this->verified_at = Carbon::now();
        return $this->save();
    }

    public function incrementAttempts()
    {
        $this->attempt_count = ($this->attempt_count ?? 0) + 1;
        return $this->save();
    }

    public function hasExceededMaxAttempts()
    {
        return $this->attempt_count >= config('auth.otp.max_attempts', 5);
    }
}
