<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\EmailVerificationController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\AwarenessController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\User\ConsultancyController as UserConsultancyController;
use App\Http\Controllers\TermsAndConditionsController\TermsAndConditionsController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\User\CookieConsentController;

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);

Route::post('/cookie-consent', [CookieConsentController::class, 'store']);
Route::get('/cookie-consent/status', [CookieConsentController::class, 'status']);
Route::post('/cookie-consent/withdraw', [CookieConsentController::class, 'withdraw']);

Route::get('/user/token-refresh', [AuthController::class, 'Refresh'])->name('api.user.token.refresh');

Route::middleware('UserAuthCheck')->group(function () {
    Route::post('/user-register', [AuthController::class, 'Register'])->name('api.user.register');
    Route::get('/terms-and-conditions', [TermsAndConditionsController::class, 'getTermsAndConditions']);
    Route::post('/user-login', [AuthController::class, 'Login'])->name('api.user.login');
    Route::post('/user-forgot-password', [AuthController::class, 'ForgotPassword'])->name('api.user.forgot.password');
    Route::post('/user-reset-password', [AuthController::class, 'ResetPassword'])->name('api.user.reset.password');
    Route::post('/google-auth', [AuthController::class, 'GoogleAuth'])->name('api.user.google.auth');
});

// Public Certificate Verification Route (no authentication required)
Route::get('/certificate/verify/{course_id}/{user_id}/{user_hash}', [AwarenessController::class, 'verifyCertificate']);

Route::middleware('auth:api')->group(function () {
    Route::get('/user-logout', [AuthController::class, 'Logout'])->name('api.user.logout');

    // Email Verification Routes
    Route::get('/user-email-verification-status', [EmailVerificationController::class, 'checkVerificationStatus'])->name('api.user.email.verification.status');
    Route::post('/user-verify-email-otp', [EmailVerificationController::class, 'verifyEmailOtp'])->name('api.user.verify.email.otp');
    Route::middleware('OtpRateLimit')->get('/user-resend-email-otp', [EmailVerificationController::class, 'resendEmailOtp'])->name('api.user.resend.email.otp');
    
    // Subscription routes
    Route::post('/subscribe/checkout', [SubscriptionController::class, 'createCheckoutSession']);
    Route::post('/subscribe/success', [SubscriptionController::class, 'handleCheckoutSuccess']);
    Route::get('/subscription', [SubscriptionController::class, 'getSubscription']);
    Route::post('/subscription/cancel', [SubscriptionController::class, 'cancelSubscription']);
    Route::post('/subscription/purchase-additional-services', [SubscriptionController::class, 'purchaseAdditionalServices']);
    Route::post('/subscription/purchase-additional-services/success', [SubscriptionController::class, 'handleAdditionalServicesSuccess']);
    Route::get('/pricing/list', [PricingController::class, 'getAllPricing']);
    
    // Search routes
    Route::post('/search', [SearchController::class, 'search']);
    Route::get('/search/suggestions', [SearchController::class, 'suggestions']);
    
    // Notification routes
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('api.notifications');
        Route::get('/count', [NotificationController::class, 'count'])->name('api.notifications.count');
        Route::post('/mark-read', [NotificationController::class, 'markAsRead'])->name('api.notifications.mark-read');
        Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('api.notifications.mark-all-read');
        Route::delete('/{id}', [NotificationController::class, 'delete'])->name('api.notifications.delete');
    });
    
    Route::prefix('/portal')->group(function () {    
        //API routes for user profile related actions
        Route::group(['prefix' => 'profile'], function () {
            Route::post('/update', [PortalController::class, 'profile_update'])->name('api.user.profile.update');
            Route::post('/update-password', [PortalController::class, 'profile_update_password'])->name('api.user.profile.update.password');
        });

        // API routes for user-evaluation related actions
        Route::group(['prefix' => 'user'], function () {
            Route::get('/evaluation/all', [PortalController::class, 'user_evaluations'])->name('api.user.evaluations');
            Route::post('/evaluation/delete', [EvaluationController::class, 'user_evaluation_delete'])->name('api.user.evaluation.delete');
            Route::post('/evaluation/report', [EvaluationController::class, 'user_evaluation_report'])->name('portal.user.evaluation.report');
            Route::post('/evaluation/details', [EvaluationController::class, 'user_evaluation_details'])->name('portal.user.evaluation.details');
            Route::post('/evaluation/question/single', [EvaluationController::class, 'user_evaluation_question_single'])->name('portal.user.evaluation.question.single');
            Route::post('/evaluation/question/single/chatGPT', [EvaluationController::class, 'user_evaluation_question_single_chatGPT'])->name('portal.user.evaluation.question.single.chatGPT');
            Route::post('/evaluation/question/single/update', [EvaluationController::class, 'user_evaluation_question_single_update'])->name('portal.user.evaluation.question.single.update');
            Route::get('/evaluation/certificate/{evaluation_id}', [EvaluationController::class, 'user_evaluation_certificate'])->name('portal.user.evaluation.certificate');
        });

        // API routes for risk-evaluation related actions
        Route::group(['prefix' => 'risk/evaluation'], function () {
            Route::post('/submit', [EvaluationController::class, 'risk_evaluation'])->name('portal.evaluation.submit');
            Route::post('/technical/questions', [EvaluationController::class, 'evaluation_technical_questions'])->name('portal.evaluation.technical.questions');
            Route::post('/question/groups', [EvaluationController::class, 'evaluation_question_groups'])->name('portal.evaluation.question.groups');
            Route::post('/fd/sector/details', [EvaluationController::class, 'evaluation_fd_sector_single'])->name('portal.evaluation.fd.sector.single');
            Route::post('/fd/questions', [EvaluationController::class, 'evaluation_fd_questions'])->name('portal.evaluation.fd.questions');
            Route::post('/non-technical/questions', [EvaluationController::class, 'evaluation_non_technical_questions'])->name('portal.evaluation.non.technical.questions');
            Route::post('/fd/sectors', [EvaluationController::class, 'evaluation_fd_sectors'])->name('portal.evaluation.fd.sectors');
            Route::post('/sectors', [EvaluationController::class, 'evaluation_sectors'])->name('portal.evaluation.sectors');
        
            // Enhanced evaluation routes
            Route::post('/submit/enhanced', [EvaluationController::class, 'risk_evaluation_enhanced'])->name('portal.evaluation.submit.enhanced');
            Route::post('/compliance/status', [EvaluationController::class, 'regulatory_compliance_status'])->name('portal.evaluation.compliance.status');
            Route::post('/priority/actions', [EvaluationController::class, 'generate_priority_actions'])->name('portal.evaluation.priority.actions');
            
            // AI system classification routes
            Route::get('/ai-systems/types', [EvaluationController::class, 'get_ai_system_types'])->name('portal.evaluation.ai.types');
            Route::post('/ai-systems/classify', [EvaluationController::class, 'classify_ai_system'])->name('portal.evaluation.ai.classify');
            
            // Regulatory context routes
            Route::get('/regulatory/regions', [EvaluationController::class, 'get_regulatory_regions'])->name('portal.evaluation.regulatory.regions');
            Route::post('/regulatory/context', [EvaluationController::class, 'set_regulatory_context'])->name('portal.evaluation.regulatory.context');
            Route::post('/regulatory/requirements', [EvaluationController::class, 'get_regulatory_requirements'])->name('portal.evaluation.regulatory.requirements');
            
            // Enhanced reporting routes
            Route::post('/report/enhanced', [EvaluationController::class, 'get_enhanced_report'])->name('portal.evaluation.report.enhanced');
            Route::post('/report/compliance', [EvaluationController::class, 'get_compliance_report'])->name('portal.evaluation.report.compliance');
            Route::post('/report/export', [EvaluationController::class, 'export_enhanced_report'])->name('portal.evaluation.report.export');

        });

        // Awareness Evaluation routes
        Route::group(['prefix' => 'awareness'], function () {
            Route::get('courses', [AwarenessController::class, 'getCourses']);
            Route::get('evaluations', [AwarenessController::class, 'getUserEnrolledCourses']);
            Route::get('single/{id}', [AwarenessController::class, 'getSingleCourse']);
            Route::get('single/{id}/certificate', [AwarenessController::class, 'downloadCourseCertificate']);
            Route::post('single/{id}/certificate/bkash-payment', [AwarenessController::class, 'makeBkashPayment']);
            Route::post('single/{id}/certificate/stripe-payment', [AwarenessController::class, 'initializeStripePayment']);
            Route::post('certificate/stripe-payment-verify', [AwarenessController::class, 'verifyStripePayment']);
            Route::post('single/{id}/certificate/validate-coupon', [AwarenessController::class, 'validateDiscountCoupon']);
            Route::prefix('{awareness_id}/topic/{topic_id}/lesson')->group(function () {
                Route::get('single/{id}/complete', [AwarenessController::class, 'markAsComplete']);
                Route::post('single/{id}/quiz/submit', [AwarenessController::class, 'submitQuiz']);
            });
        });
    });

    // User Consultancy Routes
    Route::prefix('secure/user/consultancy')->group(function () {
        Route::post('slots/available', [UserConsultancyController::class, 'getAvailableSlots']);
        Route::post('book', [UserConsultancyController::class, 'bookSession']);
        Route::post('my-bookings', [UserConsultancyController::class, 'getMyBookings']);
        Route::post('cancel', [UserConsultancyController::class, 'cancelBooking']);
        Route::get('usage', [UserConsultancyController::class, 'getMyUsage']);
        Route::get('upcoming', [UserConsultancyController::class, 'getUpcomingSessions']);
    });
});