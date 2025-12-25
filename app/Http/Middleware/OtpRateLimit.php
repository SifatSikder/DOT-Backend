<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class OtpRateLimit
{
    private function incrementCounters($userId, $ipAddress)
    {
        $userHourlyKey = "otp_user_hourly:{$userId}";
        $userDailyKey = "otp_user_daily:{$userId}";
        $ipHourlyKey = "otp_ip_hourly:{$ipAddress}";
        $ipDailyKey = "otp_ip_daily:{$ipAddress}";

        Cache::put($userHourlyKey, Cache::get($userHourlyKey, 0) + 1, 3600);
        Cache::put($userDailyKey, Cache::get($userDailyKey, 0) + 1, 86400);
        Cache::put($ipHourlyKey, Cache::get($ipHourlyKey, 0) + 1, 3600);
        Cache::put($ipDailyKey, Cache::get($ipDailyKey, 0) + 1, 86400);
    }
    
    private function checkRateLimits($userId, $ipAddress)
    {
        $hourlyLimit = config('auth.otp.rate_limit_per_hour', 3);
        $dailyLimit = config('auth.otp.rate_limit_per_day', 15);

        $userHourlyCount = Cache::get("otp_user_hourly:{$userId}", 0);
        $userDailyCount = Cache::get("otp_user_daily:{$userId}", 0);
        $ipHourlyCount = Cache::get("otp_ip_hourly:{$ipAddress}", 0);
        $ipDailyCount = Cache::get("otp_ip_daily:{$ipAddress}", 0);

        if ($userHourlyCount >= $hourlyLimit) return ['allowed'=>false,'message'=>"Too many OTP requests. Please wait before requesting another OTP."];
        if ($userDailyCount >= $dailyLimit) return ['allowed'=>false,'message'=>"Daily OTP limit exceeded. Please try again tomorrow."];

        $ipHourlyLimit = min($hourlyLimit, 10);
        if ($ipHourlyCount >= $ipHourlyLimit) return ['allowed'=>false,'message'=>"Too many OTP requests from this location. Please wait before trying again."];

        $ipDailyLimit = min($dailyLimit, 50);
        if ($ipDailyCount >= $ipDailyLimit) return ['allowed'=>false,'message'=>"Daily request limit exceeded from this location. Please try again tomorrow."];

        return ['allowed'=>true];
    }

    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (!$user) return response()->json(['status'=>401,'error'=>'User not authenticated'], 200);

        $userId = $user->_id;
        $ipAddress = $request->ip();

        $rateLimitCheck = $this->checkRateLimits($userId, $ipAddress);
        if (!$rateLimitCheck['allowed']) return response()->json(['status'=>429,'error'=>$rateLimitCheck['message']], 200);

        $this->incrementCounters($userId, $ipAddress);
        return $next($request);
    }
}