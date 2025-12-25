<?php
// app/Services/ConsultancyService.php
namespace App\Services;

use App\Models\User;
use App\Models\CustomPackage;
use App\Models\ConsultancyUsage;
use App\Models\ConsultancyBooking;
use Carbon\Carbon;

class ConsultancyService
{
    /**
     * Initialize consultancy for user when they subscribe to a package
     */
    public static function initializeForUser($userId, $packageId)
    {
        try {
            $user = User::findOrFail($userId);
            $package = CustomPackage::findOrFail($packageId);
            // Calculate total consultancy minutes
            $onlineHours = (int) ($package->online_consultancy_hours ?? 0);
            $totalMinutes = $onlineHours * 60;

            // Create or update consultancy usage
            ConsultancyUsage::updateOrCreate(
                ['user_id' => $userId],
                [
                    'package_id' => $packageId,
                    'total_hours_allocated' => $onlineHours,
                    'total_minutes_allocated' => $totalMinutes,
                    'used_minutes' => 0,
                    'remaining_minutes' => $totalMinutes,
                    'reset_date' => Carbon::now()->addYear(),
                ]
            );

            return ['status' => 'success', 'message' => 'Consultancy initialized successfully'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Update consultancy when user changes package
     */
    public static function updateForPackageChange($userId, $oldPackageId, $newPackageId)
    {
        try {
            $newPackage = CustomPackage::findOrFail($newPackageId);
            $usage = ConsultancyUsage::where('user_id', $userId)->first();

            // Calculate new allocation
            $onlineHours = (int)($newPackage->online_consultancy_hours ?? 0);
            $newTotalMinutes = $onlineHours * 60;

            if ($usage) {
                // Keep used minutes, update allocation and remaining
                $usage->package_id = $newPackageId;
                $usage->total_hours_allocated = $onlineHours;
                $usage->total_minutes_allocated = $newTotalMinutes;
                $usage->remaining_minutes = max(0, $newTotalMinutes - $usage->used_minutes);
                $usage->save();
            } else {
                // Create new usage record
                self::initializeForUser($userId, $newPackageId);
            }

            return ['status' => 'success', 'message' => 'Consultancy updated for package change'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Check if user needs upgrade notification
     */
    public static function checkUpgradeNotification($userId)
    {
        $usage = ConsultancyUsage::where('user_id', $userId)->first();
        
        if (!$usage) {
            return [
                'needs_upgrade' => true,
                'message' => 'No consultancy access available. Upgrade your package to book sessions.',
                'remaining_minutes' => 0
            ];
        }

        $needsUpgrade = false;
        $message = '';

        if ($usage->remaining_minutes <= 0) {
            $needsUpgrade = true;
            $message = 'No consultancy hours remaining. Upgrade your package to continue booking sessions.';
        } elseif ($usage->remaining_minutes <= 60) {
            $needsUpgrade = true;
            $message = 'You have less than 1 hour of consultancy remaining. Consider upgrading your package.';
        } elseif ($usage->remaining_minutes <= 120) {
            $message = 'You have less than 2 hours of consultancy remaining.';
        }

        return [
            'needs_upgrade' => $needsUpgrade,
            'message' => $message,
            'remaining_minutes' => $usage->remaining_minutes,
            'remaining_hours' => round($usage->remaining_minutes / 60, 1)
        ];
    }

    public static function recalculateUsageForPackage($packageId)
    {
        try {
            $package = CustomPackage::findOrFail($packageId);

            $onlineHours = (int)($package->online_consultancy_hours ?? 0);
            $newTotalMinutes = $onlineHours * 60;

            $usages = ConsultancyUsage::where('package_id', $packageId)->get();
            foreach ($usages as $usage) {
                $usage->total_hours_allocated = (int) $onlineHours;
                $usage->total_minutes_allocated = (int) $newTotalMinutes;
                $usage->remaining_minutes = max(0, (int) $newTotalMinutes - (int) $usage->used_minutes);
                $usage->save();
            }
            return ['status' => 'success', 'updated' => $usages->count()];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Get consultancy usage summary for dashboard
     */
    public static function getUsageSummary($userId)
    {
        $usage = ConsultancyUsage::where('user_id', $userId)->first();
        
        if (!$usage) {
            return [
                'has_access' => false,
                'total_hours' => 0,
                'used_hours' => 0,
                'remaining_hours' => 0,
                'usage_percentage' => 0,
                'package_name' => 'No Package'
            ];
        }

        $package = CustomPackage::find($usage->package_id);
        $usagePercentage = $usage->total_minutes_allocated > 0 
            ? ($usage->used_minutes / $usage->total_minutes_allocated) * 100 
            : 0;

        return [
            'has_access' => true,
            'total_hours' => $usage->total_hours_allocated,
            'used_hours' => round($usage->used_minutes / 60, 1),
            'remaining_hours' => round($usage->remaining_minutes / 60, 1),
            'usage_percentage' => round($usagePercentage, 1),
            'package_name' => $package->package_name ?? 'Unknown Package',
            'reset_date' => $usage->reset_date
        ];
    }

    /**
     * Cancel all future bookings for a user (used when downgrading)
     */
    public static function cancelFutureBookings($userId, $reason = 'Package downgrade')
    {
        try {
            $futureBookings = ConsultancyBooking::where('user_id', $userId)
                ->where('status', 'confirmed')
                ->whereHas('slot', function($query) {
                    $query->where('date', '>', now());
                })
                ->get();

            foreach ($futureBookings as $booking) {
                $booking->status = 'cancelled';
                $booking->cancellation_reason = $reason;
                $booking->save();

                // Refund minutes
                $usage = ConsultancyUsage::where('user_id', $userId)->first();
                if ($usage) {
                    $usage->used_minutes -= $booking->duration_minutes;
                    $usage->remaining_minutes += $booking->duration_minutes;
                    $usage->save();
                }
            }

            return [
                'status' => 'success', 
                'cancelled_bookings' => count($futureBookings),
                'message' => count($futureBookings) . ' future bookings cancelled'
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Send reminder notifications for upcoming sessions
     */
    public static function sendUpcomingSessionReminders()
    {
        try {
            // Get sessions starting in 24 hours
            $upcomingSessions = ConsultancyBooking::with(['user', 'slot'])
                ->where('status', 'confirmed')
                ->where('reminder_sent', false)
                ->whereHas('slot', function($query) {
                    $query->whereBetween('start_time', [
                        Carbon::now()->addHours(23),
                        Carbon::now()->addHours(25)
                    ]);
                })
                ->get();

            $sentCount = 0;

            foreach ($upcomingSessions as $booking) {
                // Send email reminder (implement your email service here)
                // Mail::to($booking->user->email)->send(new ConsultancyReminder($booking));
                
                $booking->reminder_sent = true;
                $booking->save();
                $sentCount++;
            }

            return [
                'status' => 'success',
                'reminders_sent' => $sentCount,
                'message' => "{$sentCount} reminders sent successfully"
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Generate meeting link for online session
     */
    public static function generateMeetingLink($booking)
    {
        try {
            // Generate unique meeting ID
            $meetingId = 'cons_' . $booking->booking_reference . '_' . time();
            
            // You can integrate with your preferred video conferencing service
            // Examples: Zoom, Google Meet, Microsoft Teams, etc.
            
            // For now, we'll use a generic meeting link format
            $baseUrl = config('app.meeting_base_url', 'https://meet.example.com');
            $meetingLink = "{$baseUrl}/join/{$meetingId}";
            
            // Update booking with meeting link
            $booking->meeting_link = $meetingLink;
            $booking->save();
            
            return [
                'status' => 'success',
                'meeting_link' => $meetingLink,
                'meeting_id' => $meetingId
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Get available time slots based on admin configuration
     */
    public static function getAvailableTimeSlots($date, $type, $country = null)
    {
        try {
            $query = \App\Models\ConsultancySlot::where('date', $date)
                ->where('type', $type)
                ->where('is_active', true)
                ->whereRaw('(SELECT COUNT(*) FROM consultancy_bookings WHERE slot_id = consultancy_slots._id AND status = "confirmed") < max_capacity');

            if ($type === 'in_person' && $country) {
                $query->where('country', $country);
            }

            $slots = $query->orderBy('start_time', 'asc')->get();

            return [
                'status' => 'success',
                'slots' => $slots->map(function($slot) {
                    return [
                        'id' => $slot->_id,
                        'start_time' => $slot->start_time,
                        'end_time' => $slot->end_time,
                        'duration_minutes' => $slot->duration_minutes,
                        'available_capacity' => $slot->available_capacity,
                        'location' => $slot->location,
                        'address' => $slot->address,
                    ];
                })
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Validate booking request
     */
    public static function validateBookingRequest($userId, $slotId)
    {
        try {
            $user = User::findOrFail($userId);
            $slot = \App\Models\ConsultancySlot::findOrFail($slotId);
            $usage = ConsultancyUsage::where('user_id', $userId)->first();

            $errors = [];

            // Check if slot is available
            if (!$slot->is_active) {
                $errors[] = 'This time slot is no longer available.';
            }

            if ($slot->is_full) {
                $errors[] = 'This time slot is fully booked.';
            }

            // Check if slot is in the past
            if (Carbon::parse($slot->start_time)->isPast()) {
                $errors[] = 'Cannot book sessions in the past.';
            }

            // Check user's consultancy access
            if (!$usage) {
                $errors[] = 'No consultancy access. Please upgrade your package.';
            } elseif (!$usage->canBookDuration($slot->duration_minutes)) {
                $errors[] = 'Insufficient consultancy hours remaining for this session.';
            }

            // Check for existing booking
            $existingBooking = \App\Models\ConsultancyBooking::where('user_id', $userId)
                ->where('slot_id', $slotId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->first();

            if ($existingBooking) {
                $errors[] = 'You already have a booking for this time slot.';
            }

            return [
                'valid' => empty($errors),
                'errors' => $errors,
                'remaining_minutes' => $usage ? $usage->remaining_minutes : 0
            ];
        } catch (\Exception $e) {
            return [
                'valid' => false,
                'errors' => ['Validation failed: ' . $e->getMessage()],
                'remaining_minutes' => 0
            ];
        }
    }

    /**
     * Reset monthly consultancy usage (for scheduled tasks)
     */
    public static function resetMonthlyUsage()
    {
        try {
            $usageRecords = ConsultancyUsage::where('reset_date', '<=', now())->get();
            $resetCount = 0;

            foreach ($usageRecords as $usage) {
                $usage->used_minutes = 0;
                $usage->remaining_minutes = $usage->total_minutes_allocated;
                $usage->reset_date = Carbon::now()->addMonth();
                $usage->save();
                $resetCount++;
            }

            return [
                'status' => 'success',
                'reset_count' => $resetCount,
                'message' => "{$resetCount} usage records reset successfully"
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
?>