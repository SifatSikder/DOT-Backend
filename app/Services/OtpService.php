<?php

namespace App\Services;

use App\Models\EmailOtp;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OtpService
{
    public static function generateOtpCode($length = null)
    {
        $length = $length ?? config('auth.otp.code_length', 6);
        $otp = '';
        for ($i = 0; $i < $length; $i++) $otp .= random_int(0, 9);
        return $otp;
    }

    private static function prepareEmailData($email, $otpCode, $expiresAt)
    {
        $user = User::where('email', $email)->first();
        return [
            'userName' => $user->name,
            'otpCode' => $otpCode,
            'expiresAt' => $expiresAt,
            'expiryMinutes' => config('auth.otp.expiry_minutes', 5),
            'logoUrl' => 'https://api.raidot.ai/storage/logo/raidot-logo.png'
        ];
    }

    public static function sendOtpEmail($email, $otpCode, $expiresAt)
    {
        try {
            $emailData = self::prepareEmailData($email, $otpCode, $expiresAt);
            Mail::send('emails.otp-verification', $emailData, function ($message) use ($email, $emailData) {
                $message->to($email, $emailData['userName'])->subject(env('MAIL_FROM_NAME') . ': Email Verification Code')->from(env('MAIL_FROM_ADDRESS'), env('MAIL_FROM_NAME'));
            });
            Log::info('OTP email sent successfully', ['email' => $email]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send OTP email', ['email' => $email,'error' => $e->getMessage()]);
            return false;
        }
    }

    public static function createAndSendOtp($userId, $email, $ipAddress = null, $userAgent = null)
    {
        try {
            EmailOtp::where('user_id', $userId)->active()->update(['verified_at' => Carbon::now()]);

            $otpCode = self::generateOtpCode();
            $expiresAt = Carbon::now()->addMinutes(config('auth.otp.expiry_minutes', 5));

            $emailOtp = EmailOtp::create([
                'user_id' => $userId,
                'email' => $email,
                'otp_code' => Hash::make($otpCode),
                'expires_at' => $expiresAt,
                'attempt_count' => 0,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ]);
            
            $emailSent = self::sendOtpEmail($email, $otpCode, $expiresAt);
            if (!$emailSent) {
                $emailOtp->delete();
                return [ 'status' => 500, 'error' => 'Failed to send OTP email. Please try again.'];
            }
            Log::info('OTP created and sent successfully', ['user_id'=>$userId,'email'=>$email,'expires_at'=>$expiresAt->toDateTimeString(),'ip_address'=>$ipAddress]);
            return ['status'=>200,'msg'=>'OTP sent successfully','data'=>['expires_at'=>$expiresAt->timestamp]];

        } catch (\Exception $e) {
            Log::error('Failed to create and send OTP', ['user_id'=>$userId,'email'=>$email,'error'=>$e->getMessage(),'trace'=>$e->getTraceAsString()]);
            return [ 'status' => 500, 'error' => 'Failed to send OTP. Please try again later.'];
        }
    }

    public static function verifyOtp($userId, $otpCode, $ipAddress = null)
    {
        try {
            $emailOtp = EmailOtp::where('user_id', $userId)->active()->orderBy('created_at', 'desc')->first();

            if (!$emailOtp) return ['status' => 400,'error' => 'No valid OTP found. Please request a new OTP.'];
            if ($emailOtp->isExpired()) return [ 'status' => 400, 'error' => 'OTP has expired. Please request a new OTP.'];
            if ($emailOtp->hasExceededMaxAttempts()) return [ 'status' => 400, 'error' => 'Maximum verification attempts exceeded. Please request a new OTP.'];

            $emailOtp->incrementAttempts();

            if (!Hash::check($otpCode, $emailOtp->otp_code)) {
                Log::warning('Invalid OTP attempt', ['user_id'=>$userId,'attempt_count'=>$emailOtp->attempt_count,'ip_address'=>$ipAddress]);
                return [ 'status' => 400, 'error' => 'Invalid OTP code. Please try again.'];
            }
            $emailOtp->markAsVerified();

            $user = User::find($userId);
            if ($user) {
                $user->update(['email_verified' => true]);
                NotificationService::create($userId,'Email Verified','Your email address has been successfully verified.','email_verified','/portal/profile');
            }
            Log::info('OTP verified successfully', ['user_id'=>$userId,'email'=>$emailOtp->email,'ip_address'=>$ipAddress]);
            return ['status'=>200,'msg'=>'Email verified successfully','data'=>['user'=>$user]];

        } catch (\Exception $e) {
            Log::error('Failed to verify OTP', ['user_id'=>$userId,'error'=>$e->getMessage(),'trace'=>$e->getTraceAsString()]);
            return [ 'status' => 500, 'error' => 'Failed to verify OTP. Please try again later.'];
        }
    }

    public static function cleanupExpiredOtps()
    {
        try {
            $bufferHours = config('auth.otp.cleanup_buffer_hours', 2);
            $cutoffTime = Carbon::now()->subHours($bufferHours);
            $deletedCount = EmailOtp::where('expires_at', '<', $cutoffTime)->delete();
            Log::info('Cleaned up expired OTPs', ['deleted_count'=>$deletedCount,'cutoff_time'=>$cutoffTime->toDateTimeString(),'buffer_hours'=>$bufferHours]);
            return $deletedCount;
        } catch (\Exception $e) {
            Log::error('Failed to cleanup expired OTPs', ['error'=>$e->getMessage(),'trace'=>$e->getTraceAsString()]);
            return 0;
        }
    }
}