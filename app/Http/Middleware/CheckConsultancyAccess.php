<?php

// app/Http/Middleware/CheckConsultancyAccess.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\ConsultancyUsage;

class CheckConsultancyAccess
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();
        
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Check if user has consultancy access
        $usage = ConsultancyUsage::where('user_id', $user->_id)->first();
        
        if (!$usage) {
            return response()->json([
                'error' => 'No consultancy access. Please upgrade your package.',
                'upgrade_required' => true
            ], 403);
        }

        if ($usage->remaining_minutes <= 0) {
            return response()->json([
                'error' => 'No consultancy hours remaining. Please upgrade your package.',
                'upgrade_required' => true,
                'remaining_minutes' => 0
            ], 403);
        }

        return $next($request);
    }
}
?>