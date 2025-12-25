<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model;

class PackagePurchase  extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'package_purchases';

    protected $fillable = [
        'pricing_package_id',
        'user_id',
        'status',
        'status_cause',
        'payment_details',
        'stripe_customer',
        'stripe_subscription',
        'expires_at',
    ];

    protected $casts = [
        'status' => 'string',
        'status_cause' => 'string',
        'expires_at' => 'datetime',
        'payment_details' => 'array',
    ];

    protected $attributes = [
        'status_cause' => 'default',
    ];
    public function package()
    {
        return $this->belongsTo(CustomPackage::class, 'pricing_package_id', '_id');
    }

    public function addPayment(array $paymentData): void
    {
        $payments = $this->payment_details ?? [];
        $payment = array_merge(['recorded_at' => now()->toISOString(), 'payment_type' => 'unknown'], $paymentData);

        $payments[] = $payment;
        $this->payment_details = $payments;
    }
}