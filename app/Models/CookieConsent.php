<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model as Eloquent;
use Carbon\Carbon;

class CookieConsent extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'cookie_consents';

    protected $fillable = [
        'user_id', 
        'session_id', 
        'ip_address',
        'user_agent', 
        'consent_status', 
        'consent_categories', 
        'consent_date', 'expires_at', 
        'is_active', 
        'withdrawal_date', 
        'consent_version'
    ];

    protected $casts = [
        'consent_date' => 'datetime', 
        'expires_at' => 'datetime', 
        'withdrawal_date' => 'datetime', 
        'consent_categories' => 'array', 
        'is_active' => 'boolean'
    ];

    public $timestamps = true;

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', '_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('expires_at', '>', Carbon::now());
    }

    public function scopeAccepted($query)
    {
        return $query->where('consent_status', 'accepted');
    }

    public function scopeDeclined($query)
    {
        return $query->where('consent_status', 'declined');
    }

    public function isExpired()
    {
        return Carbon::now()->greaterThan($this->expires_at);
    }

    public function withdraw()
    {
        $this->update(['is_active' => false, 'withdrawal_date' => Carbon::now()]);
    }
}