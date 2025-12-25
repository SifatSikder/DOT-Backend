<?php

namespace App\Repositories\User;

use App\Helpers;
use App\Models\User;
use App\Models\Evaluation;
use App\Models\EmailOtp;
use App\Services\SubscriptionService;
use App\Services\NotificationService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthRepository
{
    private static function formatValidationErrors($errors): array
    {
        $formatted = [];
        if (method_exists($errors, 'toArray')) $errors = $errors->toArray();
        foreach ($errors as $field => $messages) $formatted[$field] = is_array($messages) ? $messages[0] : $messages;
        return $formatted;
    }

    private static function validateInput(array $input, array $rules, bool $formatErrors = true): array
    {
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            return ['error' => $formatErrors ? self::formatValidationErrors($validator->errors()) : $validator->errors()];
        }
        return ['success' => true];
    }

    private static function createUserRecord(array $input): User
    {
        return User::create([
            'firebase_uid' => $input['firebase_uid'] ?? null,
            'first_name' => $input['first_name'], 'last_name' => $input['last_name'], 'name' => $input['first_name'] . ' ' . $input['last_name'],
            'email' => $input['email'], 'password' => $input['password'] ? bcrypt($input['password']) : null, 'phone' => $input['phone'] ?? null,
            'company' => $input['company'] ?? null, 'website' => $input['website'] ?? null, 'agreeToTerms' => $input['agreeToTerms'],
            'country' => $input['country'] ?? null, 'country_code' => $input['country_code'] ?? null,
            'avatar' => $input['avatar'] ?? null, 'email_verified' => $input['email_verified'] ?? false, 'provider' => $input['provider'] ?? null,
            'stripe_customer' => null, 'subscription' => null, 'subscription_type' => 'free',
            'activation_code' => null, 'reset_code' => null, 'remember_token' => null,
        ]);
    }

    private static function sendRegistrationNotifications(string $userId, string $userName): void
    {
        NotificationService::welcomeUser($userId, $userName);
        NotificationService::create($userId, 'Getting Started with RaiDOT', 'Start your AI risk evaluation journey! Try our risk assessment tools and explore our awareness courses.', 'getting_started', '/portal/dashboard', ['step' => 'registration_complete']);
        NotificationService::create($userId, 'Email Verification Required', 'Please verify your email address to secure your account and access all features.', 'email_verification_required', '/portal/profile', ['action' => 'verify_email']);
    }

    private static function sendLoginNotifications(string $userId): void
    {
        NotificationService::create($userId, 'Welcome Back!', 'You have successfully logged into your RaiDOT account.', 'login_success', '/portal/dashboard', ['login_time' => now()->toDateTimeString()]);

        $unfinishedEvaluations = Evaluation::where('user_id', $userId)->whereNull('report')->count();
        if ($unfinishedEvaluations > 0) {
            NotificationService::create($userId, 'Continue Your Evaluations', "You have {$unfinishedEvaluations} unfinished evaluation(s). Complete them to get your risk analysis results.", 'reminder', '/portal/user/evaluation/all', ['count' => $unfinishedEvaluations]);
        }
    }

    private static function sendPasswordResetNotifications(string $userId): void
    {
        NotificationService::create($userId, 'Password Reset Requested', 'A password reset link has been sent to your email address. The link will expire in 24 hours.', 'password_reset', null, ['reset_time' => now()->toDateTimeString()]);
    }

    private static function sendPasswordResetSuccessNotifications(string $userId): void
    {
        NotificationService::create($userId, 'Password Reset Successful', 'Your password has been successfully reset. If you didn\'t make this change, please contact support immediately.', 'password_reset_success', '/portal/profile', ['reset_time' => now()->toDateTimeString()]);
        NotificationService::securityAlert($userId, 'Your account password was recently changed. If this wasn\'t you, please contact support immediately.');
    }

    public static function register(Request $request): array
    {
        try {
            $input = $request->input();
            $validation = self::validateInput($input, [
                'first_name' => 'required|min:3',
                'last_name' => 'required|min:3',
                'email' => 'required|unique:users,email',
            ]);
            if (isset($validation['error'])) return ['status' => 500, 'error' => $validation['error']];

            $user = self::createUserRecord($input);
            $token = JWTAuth::fromUser($user);
            $package = (new SubscriptionService())->createFreeSubscription($user->_id);

            self::sendRegistrationNotifications($user->_id, $user->name);

            $otpSent = false;
            try {
                $otpResult = OtpService::createAndSendOtp($user->_id, $user->email);
                $otpSent = $otpResult['status'] === 200;
            } catch (\Exception $e) {
                Log::warning('Failed to send OTP during registration', ['user_id'=>$user->_id,'email'=>$user->email,'error'=>$e->getMessage()]);
            }
            return ['status'=>200,'msg'=>'Registration successful... Redirecting...','data'=>['token'=>$token,'user'=>$user,'pkg'=>$package,'email_verification_otp_sent'=>$otpSent]];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function login(Request $request): array
    {
        try {
            $input = $request->input();
            $validation = self::validateInput($input, [
                'email' => 'required|exists:users,email',
                'password' => 'required|min:6',
            ]);
            if (isset($validation['error'])) return ['status' => 500, 'error' => $validation['error']];

            if (!$token = JWTAuth::attempt($request->only('email', 'password'))) {
                $user = User::where('email', $input['email'])->first();
                if ($user) NotificationService::securityAlert($user->_id, 'Failed login attempt detected for your account. If this wasn\'t you, please secure your account.');
                return ['status' => 401, 'error' => ['password' => 'Wrong Password! Please try again.']];
            }

            $user = Auth::user();
            self::sendLoginNotifications($user->_id);

            if (!$user->isEmailVerified()) {
                NotificationService::create($user->_id, 'Email Verification Pending', 'Please verify your email address to secure your account and access all features.', 'email_verification_reminder', '/portal/profile', ['action' => 'verify_email']);

                $activeOtp = EmailOtp::where('user_id', $user->_id)->active()->first();
                if (!$activeOtp) {
                    $ipAddress = $request->ip();
                    $userAgent = $request->header('User-Agent');
                    $otpResult = OtpService::createAndSendOtp($user->_id, $user->email, $ipAddress, $userAgent);
                    if ($otpResult['status'] === 200) Log::info('OTP sent automatically during login for unverified user', ['user_id' => $user->_id,'email' => $user->email]);
                }
            }
            return ['status' => 200, 'msg' => 'Login successful! Redirecting...', 'data' => ['token' => $token, 'user' => $user, 'email_verified' => $user->isEmailVerified()]];
        } catch (JWTException $e) {
            return ['status' => 500, 'error' => ['server' => [$e->getMessage()]]];
        }
    }

    public static function logout(): array
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());
            Log::info('User logged out successfully');
            return ['status' => 200, 'msg' => 'Successfully logged out'];
        } catch (JWTException $e) {
            Log::info('Exception occurred', ['error' => $e->getMessage()]);
            return ['status' => 500, 'msg' => 'Could not log out'];
        }
    }

    public static function forgotPassword(Request $request): array
    {
        try {
            $input = $request->input();
            $validation = self::validateInput($input, [
                'email' => 'required|exists:users,email',
                'resetUrl' => 'required|url'
            ]);
            if (isset($validation['error'])) return ['status' => 422, 'error' => $validation['error']];

            $user = User::where('email', $input['email'])->first();
            if (!$user) return ['status' => 404, 'error' => ['email' => 'User not found! Please check your email address.']];

            $reset_code = time() . $user->id;
            $user->update(['reset_code' => $reset_code]);

            $resetLink = rtrim($input['resetUrl'], '/') . '/' . $reset_code;
            Log::info('Password reset link generated:', ['link' => $resetLink]);

            Mail::send('emails.forgot', ['userInfo' => $user, 'reset_link' => $resetLink], function ($message) use ($user) {
                $message->to($user->email, $user->name)->subject(env('MAIL_FROM_NAME') . ': Password Reset Link');
                $message->from(env('MAIL_FROM_ADDRESS'), env('MAIL_FROM_NAME'));
            });

            self::sendPasswordResetNotifications($user->_id);

            $loggedEmailBody = view('emails.forgot', ['userInfo' => $user, 'reset_link' => $resetLink])->render();
            Log::info('Password reset email sent with body:', ['to' => $user->email, 'subject' => env('MAIL_FROM_NAME') . ': Password Reset Link', 'body' => $loggedEmailBody]);

            return ['status' => 200, 'msg' => 'A password reset link has been sent to your email address. Please check your mail inbox.'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function resetPassword(Request $request): array
    {
        try {
            $input = $request->input();
            $validation = self::validateInput($input, [
                'password' => 'required|confirmed|min:6',
                'reset_code' => 'required'
            ], false);
            if (isset($validation['error'])) return ['status' => 422, 'error' => $validation['error']];

            $user = User::where('reset_code', $input['reset_code'])->first();
            Log::info('Reset password request:', ['user' => $user, 'reset_code' => $input['reset_code']]);

            if (!$user) return ['status' => 404, 'error' => ['reset_code' => ['Invalid or expired reset code.']]];

            $user->update(['reset_code' => null, 'password' => bcrypt($input['password'])]);
            self::sendPasswordResetSuccessNotifications($user->_id);

            return ['status' => 200, 'msg' => 'Your password has been reset successfully. Please log in.'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function refresh(): array
    {
        Log::info('Refresh token request');
        try {
            $newToken = JWTAuth::parseToken()->refresh();
            Log::info('Token Generated: ', ['token' => $newToken]);
            return ['status' => 200, 'token' => $newToken];
        } catch (JWTException $e) {
            Log::info('Error: ', ['error' => $e->getMessage()]);
            return ['status' => 401, 'error' => 'Token cannot be refreshed, please login again'];
        }
    }

    public static function googleAuth(Request $request): array
    {
        try {
            $input = $request->input();
            $validation = self::validateInput($input, [
                'firebase_uid' => 'required|string',
                'email' => 'required|email',
                'first_name' => 'required|string',
                'email_verified' => 'required|boolean',
                'provider' => 'required|string|in:google'
            ]);
            if (isset($validation['error'])) return ['status' => 500, 'error' => $validation['error']];

            $user = User::where('email', $input['email'])->first();

            if ($user) {
                $user->provider = 'google';
                $user->email_verified = true;
                $user->firebase_uid = $input['firebase_uid'];
                if (isset($input['avatar_url'])) $user->avatar = $input['avatar_url'];
                $user->save();

                $token = JWTAuth::fromUser($user);
                $subscriptionService = new SubscriptionService();
                $subscriptionData = $subscriptionService->fetchActiveSubscriptionData($user->_id);
                $package = $subscriptionData ? $subscriptionData['package'] : null;

                self::sendLoginNotifications($user->_id);

                return ['status' => 200, 'msg' => 'Login successful! Redirecting...', 'data' => ['token' => $token, 'user' => $user, 'pkg' => $package, 'email_verified' => $user->isEmailVerified()]];
            } else {
                $userInput = [
                    'firebase_uid' => $input['firebase_uid'],
                    'first_name' => $input['first_name'],
                    'last_name' => $input['last_name'],
                    'email' => $input['email'],
                    'password' => null,
                    'avatar' => $input['avatar_url'] ?? null,
                    'email_verified' => true,
                    'provider' => $input['provider'],
                    'agreeToTerms' => true,
                ];

                $user = self::createUserRecord($userInput);
                $token = JWTAuth::fromUser($user);
                $package = (new SubscriptionService())->createFreeSubscription($user->_id);

                self::sendRegistrationNotifications($user->_id, $user->name);

                return ['status' => 200, 'msg' => 'Registration successful... Redirecting...', 'data' => ['token' => $token, 'user' => $user, 'pkg' => $package, 'email_verified' => $user->isEmailVerified()]];
            }
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }
}
