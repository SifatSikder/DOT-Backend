<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model as Eloquent;

class CertificatePayment extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'certificate_payments';
    
    protected $fillable = [
        'user_id',
        'course_id',
        'enrollment_id',
        'transaction_id',
        'payment_status',
        'payment_method',
        'amount',
        'currency',
        'original_amount',
        'coupon_code',
        'discount_percentage'
    ];
    
    protected $hidden = [
        'updated_at',
        'created_at'
    ];
    
    public $timestamps = true;

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function course()
    {
        return $this->belongsTo(Awareness::class, 'course_id');
    }

    public function enrollment()
    {
        return $this->belongsTo(AwarenessEnrollment::class, 'enrollment_id');
    }
}
