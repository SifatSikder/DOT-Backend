<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model as Eloquent;

class ProcessedPayment extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'processed_payments';
    
    protected $fillable = [
        'user_id',
        'stripe_session_id',
        'payment_type',
        'amount',
        'currency',
        'processed_at'
    ];
    
    public $timestamps = true;
    
    protected $casts = [
        'amount' => 'float',
        'processed_at' => 'datetime'
    ];
}
