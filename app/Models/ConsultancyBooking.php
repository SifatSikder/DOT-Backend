<?php
// app/Models/ConsultancyBooking.php
namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model;

class ConsultancyBooking extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'consultancy_bookings';

    protected $fillable = [
        'user_id',
        'slot_id',
        'duration_minutes',
        'status', // 'pending', 'confirmed', 'cancelled', 'completed'
        'meeting_link',
        'notes',
        'cancellation_reason',
        'reminder_sent',
        'feedback_collected',
        'booking_reference',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'reminder_sent' => 'boolean',
        'feedback_collected' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function slot()
    {
        return $this->belongsTo(ConsultancySlot::class, 'slot_id');
    }

    public static function generateBookingReference()
    {
        return 'CONS-' . strtoupper(uniqid());
    }
}
?>