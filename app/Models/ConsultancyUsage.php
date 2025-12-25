<?php
// app/Models/ConsultancyUsage.php
namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model;

class ConsultancyUsage extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'consultancy_usage';

    protected $fillable = [
        'user_id',
        'package_id',
        'total_hours_allocated',
        'total_minutes_allocated',
        'used_minutes',
        'remaining_minutes',
        'reset_date', // when the usage resets (monthly/yearly)
        'last_booking_date',
    ];

    protected $casts = [
        'total_hours_allocated' => 'integer',
        'total_minutes_allocated' => 'integer',
        'used_minutes' => 'integer',
        'remaining_minutes' => 'integer',
        'reset_date' => 'datetime',
        'last_booking_date' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function package()
    {
        return $this->belongsTo(CustomPackage::class, 'package_id');
    }

    public function getRemainingHoursAttribute()
    {
        return round($this->remaining_minutes / 60, 2);
    }

    public function getUsedHoursAttribute()
    {
        return round($this->used_minutes / 60, 2);
    }

    public function canBookDuration($minutes)
    {
        return $this->remaining_minutes >= $minutes;
    }

    public function deductMinutes($minutes)
    {
        $this->used_minutes += $minutes;
        $this->remaining_minutes = max(0, $this->remaining_minutes - $minutes);
        $this->last_booking_date = now();
        $this->save();
    }
}
?>