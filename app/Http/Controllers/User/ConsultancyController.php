<?php
// app/Http/Controllers/User/ConsultancyController.php
namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Repositories\ConsultancyRepository;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ConsultancyController extends Controller
{
    /**
     * Get available consultancy slots for booking
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        $request->merge(['user_id' => auth()->id()]);
        $result = ConsultancyRepository::getAvailableSlots($request);
        return response()->json($result, $result['status']);
    }

    /**
     * Book a consultancy session
     */
    public function bookSession(Request $request): JsonResponse
    {
        $request->validate([
            'slot_id' => 'required|string',
            'notes' => 'nullable|string|max:500',
        ]);

        $request->merge(['user_id' => auth()->id()]);
        $result = ConsultancyRepository::bookSession($request);
        return response()->json($result, $result['status']);
    }

    /**
     * Get user's consultancy bookings
     */
    public function getMyBookings(Request $request): JsonResponse
    {
        $request->merge(['user_id' => auth()->id()]);
        $result = ConsultancyRepository::getUserBookings($request);
        return response()->json($result, $result['status']);
    }

    /**
     * Cancel a booking
     */
    public function cancelBooking(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'cancellation_reason' => 'nullable|string|max:300',
        ]);

        // Verify the booking belongs to the authenticated user
        $booking = \App\Models\ConsultancyBooking::where('_id', $request->booking_id)
                                                ->where('user_id', auth()->id())
                                                ->first();

        if (!$booking) {
            return response()->json([
                'status' => 404,
                'error' => 'Booking not found'
            ], 404);
        }

        $result = ConsultancyRepository::cancelBooking($request);
        return response()->json($result, $result['status']);
    }

    /**
     * Get user's consultancy usage
     */
    public function getMyUsage(): JsonResponse
    {
        try {
            $usage = \App\Models\ConsultancyUsage::where('user_id', auth()->id())->first();
            
            if (!$usage) {
                return response()->json([
                    'status' => 404,
                    'error' => 'Consultancy usage not found. Please contact support.'
                ], 404);
            }

            return response()->json([
                'status' => 200,
                'data' => $usage
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 500,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get upcoming sessions for user
     */
    public function getUpcomingSessions(): JsonResponse
    {
        try {
            $upcomingSessions = \App\Models\ConsultancyBooking::with('slot')
                ->where('user_id', auth()->id())
                ->where('status', 'confirmed')
                ->whereHas('slot', function($query) {
                    $query->where('date', '>=', now());
                })
                ->orderBy('created_at', 'asc')
                ->limit(5)
                ->get();

            return response()->json([
                'status' => 200,
                'data' => $upcomingSessions
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 500,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
?>