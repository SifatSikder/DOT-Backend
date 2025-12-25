<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class EmailVerificationController extends Controller
{
    public function checkVerificationStatus(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            return response()->json(['status'=>200,'msg'=>'Email verification status retrieved successfully','data'=>['email_verified'=>(bool)($user->email_verified??false)]]);
        } catch (\Exception) {
            return response()->json(['status' => 500, 'error' => 'Failed to check verification status'], 200);
        }
    }

    public function verifyEmailOtp(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $validator = Validator::make($request->all(), [
                'otp_code' => 'required|string|min:4|max:8'
            ]);
            if ($validator->fails()) return response()->json(['status' => 422, 'error' => $validator->errors()], 200);
            if ($user->email_verified) return response()->json(['status' => 400, 'error' => 'Email is already verified'], 200);

            $otpCode = $request->input('otp_code');
            $ipAddress = $request->ip();
            $result = OtpService::verifyOtp($user->_id, $otpCode, $ipAddress);
            return response()->json($result, 200);

        } catch (\Exception) {
            return response()->json(['status' => 500, 'error' => 'Failed to verify OTP. Please try again later.'], 200);
        }
    }
    
    public function resendEmailOtp(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            if ($user->email_verified) return response()->json(['status' => 400, 'error' => 'Email is already verified'], 200);
            $ipAddress = $request->ip();
            $userAgent = $request->header('User-Agent');

            $result = OtpService::createAndSendOtp($user->_id,$user->email,$ipAddress,$userAgent);
            if ($result['status'] === 200) $result['msg'] = 'New OTP sent';
            return response()->json($result, 200);

        } catch (\Exception) {
            return response()->json(['status' => 500, 'error' => 'Failed to resend OTP. Please try again later.'], 200);
        }
    }
}