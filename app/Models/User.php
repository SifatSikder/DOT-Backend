<?php

namespace App\Models;

use Illuminate\Notifications\Notifiable;
use Jenssegers\Mongodb\Eloquent\Model as Eloquent;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Auth\Authenticatable;

class User extends Eloquent implements JWTSubject, AuthenticatableContract
{
    use Authenticatable, Notifiable;

    protected $connection = 'mongodb';
    protected $collection = 'users';
    protected $guarded = [];
    protected $hidden = [
        'password',
        'stripe_customer',
        'subscription',
        'activation_code',
        'reset_code',
        'updated_at',
        'created_at',
        'remember_token',
        'firebase_uid',
    ];

    public $timestamps = true;
    protected $casts = [
        'email_verified' => 'boolean',
        'agreeToTerms' => 'boolean',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }
    public function consultancyUsage()
    {
        return $this->hasOne(ConsultancyUsage::class, 'user_id');
    }

    public function consultancyBookings()
    {
        return $this->hasMany(ConsultancyBooking::class, 'user_id');
    }

    public function getConsultancyHoursRemainingAttribute()
    {
        $usage = $this->consultancyUsage;
        return $usage ? $usage->remaining_hours : 0;
    }

    public function getConsultancyMinutesRemainingAttribute()
    {
        $usage = $this->consultancyUsage;
        return $usage ? $usage->remaining_minutes : 0;
    }

    public function isEmailVerified()
    {
        return (bool) ($this->email_verified ?? false);
    }
}
