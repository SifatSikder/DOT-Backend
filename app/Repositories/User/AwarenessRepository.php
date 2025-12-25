<?php

namespace App\Repositories\User;

use App\Models\Awareness;
use App\Models\AwarenessEnrollment;
use App\Models\AwarenessTopicLesson;
use App\Models\AwarenessCertificates;
use App\Models\CertificatePayment;
use App\Models\UserCourseLock;
use App\Services\Awareness\AwarenessProgressService;
use App\Services\Awareness\AwarenessUserService;
use App\Services\Awareness\AwarenessDataTransformer;
use App\Services\Awareness\AwarenessQuizService;
use App\Services\Awareness\AwarenessCertificateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;

class AwarenessRepository
{

    public static function getCourses(Request $request): array
    {
        try {
            $userPackageLevel = AwarenessUserService::getUserPackageLevel();

            $courses = Awareness::with('package')->where('publish', "1")->get();

            $featuredCourses = $courses->filter(function ($course) {return $course->featured === "1";
            })->map(function ($course) use ($userPackageLevel) {
                return AwarenessDataTransformer::transformCourseData($course, $userPackageLevel);
            })->values()->toArray();

            $regularCourses = $courses->filter(function ($course) {return $course->featured !== "1";
            })->map(function ($course) use ($userPackageLevel) {
                return AwarenessDataTransformer::transformCourseData($course, $userPackageLevel);
            })->values()->toArray();

            return [ 'status' => 200, 'data' => [ 'courses' => $regularCourses,'featuredCourses' => $featuredCourses]
            ];
        } catch (\Exception $e) {
            Log::error('Error in getCourses: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function getUserEnrolledCourses(Request $request): array
    {
        try {
            $courses = Awareness::with('package')->where('publish', "1")->get();

            $userPackageLevel = AwarenessUserService::getUserPackageLevel();
            $user = Auth::user();
            $userEnrollments = AwarenessEnrollment::where('user_id', $user->_id)->get();

            $enrollmentMap = [];
            foreach ($userEnrollments as $enrollment) {
                if (isset($enrollment->course_data['id']) && ($enrollment->course_data['completion_percentage'] ?? 0) > 0) {
                    $enrollmentMap[$enrollment->course_data['id']] = $enrollment;
                }
            }

            $userEnrolledCourses = $courses->filter(function ($course) use ($enrollmentMap) {
                return isset($enrollmentMap[$course->_id]);
            })->map(function ($course) use ($userPackageLevel, $enrollmentMap) {
                $enrollment = $enrollmentMap[$course->_id];
                return AwarenessDataTransformer::transformCourseData($course, $userPackageLevel, $enrollment);
            })->values()->toArray();

            return ['status' => 200, 'data' => $userEnrolledCourses];
        } catch (\Exception $e) {
            Log::error('Error in getUserEnrolledCourses: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function getSingleCourse($request, $id): array
    {
        try {
            $awareness = Awareness::getWithAllDataExceptAnswer($id);
            if ($awareness == null) return ['status' => 404, 'error' => 'No awareness course found.'];
            if ($awareness->publish != "1") return ['status' => 404, 'error' => 'Course is not published.'];
            $enrollmentData = self::createCourseEnrollment($awareness);

            return [ 'status' => 200,'data' => [ 'course' => $awareness, 'enrollment' => $enrollmentData]];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function createCourseEnrollment($awareness)
    {
        $user = Auth::user();
        $existingEnrollment = AwarenessUserService::findUserEnrollment($awareness->_id);
        if ($existingEnrollment) return $existingEnrollment;

        $processedData = AwarenessDataTransformer::processTopicsAndLessons($awareness);

        $enrollmentData = [
            'user_id' => $user->_id,
            'course_data' => [
                'id' => $awareness->_id,
                'completion_percentage' => 0,
                'total_topics' => $processedData['totalTopics'],
                'total_lessons' => $processedData['courseTotalLessons'],
                'completed_lessons' => 0,
                'certificate_eligibility' => 0,
            ],
            'topics_data' => $processedData['topicsData'],
            'lessons_data' => $processedData['lessonsData']
        ];
        return AwarenessEnrollment::create($enrollmentData);
    }

    public static function markAsComplete($awareness_id, $topic_id, $lesson_id): array
    {
        try {
            $awareness = Awareness::getWithAllDataExceptAnswer($awareness_id);
            if ($awareness == null) return ['status' => 404, 'error' => 'No awareness course found.'];
            if ($awareness->publish != "1") return ['status' => 404, 'error' => 'Course is not published.'];

            $enrollment = AwarenessUserService::findUserEnrollment($awareness_id);
            if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found'];

            $lessonIndex = AwarenessProgressService::findLessonIndex( $enrollment->lessons_data, $topic_id, $lesson_id);
            if ($lessonIndex === null) return ['status' => 404, 'error' => 'Lesson not found in enrollment'];

            $wasAlreadyCompleted = $enrollment->lessons_data[$lessonIndex]['completed'] ?? false;
            $updatedEnrollment = AwarenessProgressService::updateProgress($enrollment, $topic_id, $lessonIndex, $awareness, null, null, $wasAlreadyCompleted);
            return ['status' => 200, 'msg' => 'Lesson Completed', 'data' => $updatedEnrollment];

        } catch (\Exception $e) {
            Log::error('Error in markAsComplete: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function submitQuiz($awareness_id, $topic_id, $lesson_id): array
    {
        try {
            $awareness = Awareness::getWithAllDataExceptAnswer($awareness_id);
            if ($awareness == null) return ['status' => 404, 'error' => 'No awareness course found.'];
            if ($awareness->publish != "1") return ['status' => 404, 'error' => 'Course is not published.'];

            $enrollment = AwarenessUserService::findUserEnrollment($awareness_id);
            if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found'];

            $submittedQuestions = request()->input('questions', []);
            if (empty($submittedQuestions)) return ['status' => 422, 'error' => 'No questions submitted'];

            $lesson = AwarenessTopicLesson::with('questions')->find($lesson_id);
            if (!$lesson) return ['status' => 404, 'error' => 'Lesson not found'];

            $scoreData = AwarenessQuizService::calculateQuizScore($submittedQuestions, $lesson->questions);
            $score = $scoreData['score'];
            $submissions = $scoreData['submissions'];

            $lessonIndex = AwarenessProgressService::findLessonIndex( $enrollment->lessons_data, $topic_id, $lesson_id);
            if ($lessonIndex === null) return ['status' => 404, 'error' => 'Lesson not found in enrollment'];

            $wasAlreadyCompleted = $enrollment->lessons_data[$lessonIndex]['completed'] ?? false;
            $updatedEnrollment = AwarenessProgressService::updateProgress($enrollment, $topic_id, $lessonIndex, $awareness, $lesson, $score, $wasAlreadyCompleted, $submissions);
            return ['status' => 200, 'msg' => 'Quiz submitted successfully', 'data' => $updatedEnrollment];

        } catch (\Exception $e) {
            Log::error('Error in submitQuiz: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

public static function downloadCourseCertificate($request, $awareness_id)
{
    try {
        $user = Auth::user();
        $awareness = Awareness::getWithAllDataExceptAnswer($awareness_id);
        if ($awareness == null) return ['status' => 404, 'error' => 'No awareness course found.'];
        if ($awareness->publish != "1") return ['status' => 404, 'error' => 'Course is not published.'];

        $enrollment = AwarenessUserService::findUserEnrollment($awareness_id);
        if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found'];

        $certificate_eligibility = $enrollment->course_data['certificate_eligibility'] ?? false;
        if (!$certificate_eligibility) {
            $hasFinalExam = false;
            $finalExamPassed = false;
            
            foreach ($enrollment->lessons_data as $lessonData) {
                if (isset($lessonData['lesson_type']) && $lessonData['lesson_type'] === 'final_exam') {
                    $hasFinalExam = true;
                    $examScore = $lessonData['score'] ?? 0;
                    if ($examScore >= 80) $finalExamPassed = true;
                    break;
                }
            }
            if ($hasFinalExam && !$finalExamPassed) return ['status' => 403, 'error' => 'Certificate not available. You must achieve at least 80% on the final exam.'];
            else return ['status' => 403, 'error' => 'Certificate not available. Course completion requirements not met.'];
        }

        $existingCertificate = AwarenessCertificates::where('awareness_id', $awareness_id)->where('user_id', $user->_id)->first();
        $certificateNeedsRegeneration = false;
        
        if ($existingCertificate && $existingCertificate->file_path) {
            $certificatePath = public_path('storage/media/certificate/' . $existingCertificate->file_path);
            
            if (!file_exists($certificatePath) || filesize($certificatePath) < 1000) {
                $certificateNeedsRegeneration = true;
                Log::warning("Certificate file missing or corrupted for user {$user->_id}, course {$awareness_id}");
            }
        } else {
            $certificateNeedsRegeneration = true;
            Log::warning("Certificate record not found for user {$user->_id}, course {$awareness_id}");
        }
        
        if ($certificateNeedsRegeneration) {
            Log::info("Regenerating certificate for user {$user->_id}, course {$awareness_id}");
            if ($existingCertificate && $existingCertificate->file_path) {
                $oldPath = public_path('storage/media/certificate/' . $existingCertificate->file_path);
                if (file_exists($oldPath)) unlink($oldPath);
            }
        }

        $completionDate = self::calculateCourseCompletionDate($enrollment);
        $certificate_data = AwarenessCertificateService::prepareCertificateData($user, $awareness, $completionDate);
        $pdfData = AwarenessCertificateService::generateCertificatePDF($certificate_data, $awareness);
        
        if (!file_exists($pdfData['pdfPath']) || filesize($pdfData['pdfPath']) < 1000) throw new \Exception('Generated certificate file is invalid or corrupted');
        AwarenessCertificateService::saveCertificateRecord($awareness, $user, $pdfData['pdfName'], $completionDate);

        return response()->file($pdfData['pdfPath'], [
            'Content-Type' => 'application/pdf', 
            'Content-Disposition' => 'inline; filename="' . $pdfData['pdfName'] . '"'
        ]);

    } catch (\Exception $e) {
        Log::error('Certificate generation error: ' . $e->getMessage() . ' for user: ' . ($user->_id ?? 'unknown') . ', course: ' . $awareness_id);
        return ['status' => 500, 'error' => 'Failed to generate certificate. Please try again in a few moments.'];
    }
}
    public static function makeBkashPayment(Request $request, $id): array
    {
        try {
            $transactionId = $request->input('transaction_id');
            $user = Auth::user();
            $enrollment = AwarenessUserService::findUserEnrollment($id);
            if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found for this course'];

            $existingPayment = CertificatePayment::where('user_id', $user->_id)->where('course_id', $id)->first();

            if ($existingPayment) {
                $existingPayment->update([
                    'transaction_id' => $transactionId,
                    'payment_status' => 'pending',
                    'payment_method' => 'bkash'
                ]);
                $payment = $existingPayment;
                $message = 'Payment record updated successfully';
            } else {
                $payment = CertificatePayment::create([
                    'user_id' => $user->_id,
                    'course_id' => $id,
                    'enrollment_id' => $enrollment->_id,
                    'transaction_id' => $transactionId,
                    'payment_status' => 'pending',
                    'payment_method' => 'bkash'
                ]);
                $message = 'Payment record created successfully';
            }
            return [ 'status' => 200, 'message' => $message, 'data' => ['payment_id' => $payment->_id,'course_id' => $id,'transaction_id' => $transactionId,'status' => 'pending']];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function initializeStripePayment(Request $request, $id): array
    {
        try {
            $user = Auth::user();
            $enrollment = AwarenessUserService::findUserEnrollment($id);
            
            $course = Awareness::find($id);
            if (!$course) return ['status' => 404, 'error' => 'Course not found'];

            $lockType = $request->input('lock_type');
            $couponCode = $request->input('coupon_code');
            $discountPercentage = $request->input('discount_percentage', 0);
            $discountedPrice = $request->input('discounted_price');

            $courseCost = $course->course_cost ?? 0;
            $courseCurrency = strtolower($course->currency ?? 'usd');

            $finalPrice = $discountedPrice !== null ? $discountedPrice : $courseCost;
            if ($finalPrice <= 0) return ['status' => 400, 'error' => 'This course is free. No payment required for certificate.'];
            $unitAmount = (int)($finalPrice * 100);

            $stripe = new StripeClient(env('STRIPE_SECRET_KEY'));
            $productDescription = 'Certificate fee for course: ' . $course->title;
            if ($couponCode) $productDescription .= " (Discount applied: {$discountPercentage}%)";

            $session = $stripe->checkout->sessions->create([
                'customer_email' => $user->email,
                'client_reference_id' => $user->_id,
                'customer_creation' => 'always',
                'line_items' => [[
                    'price_data' => [
                        'currency' => $courseCurrency,
                        'product_data' => ['name' => 'Course Certificate Fee - ' . $course->title,'description' => $productDescription],
                        'unit_amount' => $unitAmount,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => env('FRONTEND_URL') . '/certificate/payment/success?session_id={CHECKOUT_SESSION_ID}&course_id=' . $id,
                'cancel_url' => env('FRONTEND_URL') . '/certificate/payment/cancel?course_id=' . $id,
                'metadata' => ['course_id' => $id,'enrollment_id' => $enrollment ? $enrollment->_id : '','user_id' => $user->_id,'coupon_code' => $couponCode ?? '','discount_percentage' => $discountPercentage,'original_price' => $courseCost,'final_price' => $finalPrice,'lock_type' => $lockType ?? '']
            ]);

            $existingPayment = CertificatePayment::where('user_id', $user->_id)->where('course_id', $id)->first();
            if ($existingPayment) {
                $existingPayment->update([
                    'transaction_id' => $session->id,
                    'payment_status' => 'pending',
                    'payment_method' => 'stripe',
                    'amount' => $finalPrice,
                    'original_amount' => $courseCost,
                    'coupon_code' => $couponCode,
                    'discount_percentage' => $discountPercentage,
                    'currency' => $course->currency
                ]);
                $payment = $existingPayment;
            } else {
                $payment = CertificatePayment::create([
                    'user_id' => $user->_id,
                    'course_id' => $id,
                    'enrollment_id' => $enrollment ? $enrollment->_id : null,
                    'transaction_id' => $session->id,
                    'payment_status' => 'pending',
                    'payment_method' => 'stripe',
                    'amount' => $finalPrice,
                    'original_amount' => $courseCost,
                    'coupon_code' => $couponCode,
                    'discount_percentage' => $discountPercentage,
                    'currency' => $course->currency
                ]);
            }
            return ['status' => 200,'msg' => 'Stripe checkout session created successfully','data' => ['checkout_url' => $session->url,'session_id' => $session->id,'payment_id' => $payment->_id,'course_id' => $id]];
        } catch (\Exception $e) {
            Log::error('Stripe session creation error: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function verifyStripePayment(Request $request): array
    {
        try {
            $courseId = $request->input('course_id');
            $user = Auth::user();
            
            $sessionId = $request->input('session_id');
            if (!$sessionId) return ['status' => 422, 'error' => 'Session ID is required'];
            
            $stripe = new StripeClient(env('STRIPE_SECRET_KEY'));
            $session = $stripe->checkout->sessions->retrieve($sessionId);
            if ($session->payment_status !== 'paid') return ['status' => 400, 'error' => 'Payment not completed'];

            $payment = CertificatePayment::where('user_id', $user->_id)->where('course_id', $courseId)->where('transaction_id', $sessionId)->first();
            if (!$payment) return ['status' => 404, 'error' => 'Payment record not found'];
            $payment->update(['payment_status' => 'completed']);

            $lockType = $session->metadata->lock_type ?? 'certificate';
            if ($lockType === 'course') {
                UserCourseLock::updateOrCreate(['user_id' => $user->_id, 'course_id' => $courseId],['course_lock' => false]);
            } else if ($lockType === 'certificate') {
                $enrollment = AwarenessUserService::findUserEnrollment($courseId);
                if ($enrollment) {
                    $courseData = $enrollment->course_data;
                    $courseData['certificate_locked'] = false;
                    $enrollment->course_data = $courseData;
                    $enrollment->save();
                }
            }
            return ['status' => 200,'msg' => 'Payment verified and access granted successfully','data' => ['payment_id' => $payment->_id,'course_id' => $courseId,'lock_type' => $lockType]];
        } catch (\Exception $e) {
            Log::error('Stripe payment verification error: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function validateDiscountCoupon(Request $request, $id): array
    {
        try {
            $couponCode = $request->input('coupon_code');
            $lockType = $request->input('lock_type');
            if (empty($couponCode)) return ['status' => 422, 'error' => 'Coupon code is required'];

            $course = Awareness::find($id);
            if (!$course) return ['status' => 404, 'error' => 'Course not found'];

            $originalPrice = $course->course_cost ?? 0;
            $currency = $course->currency ?? 'USD';
            $discountCodes = $course->discount_codes ?? [];
            if (empty($discountCodes)) return ['status' => 404, 'error' => 'No discount codes available for this course'];

            $matchedDiscount = null;
            foreach ($discountCodes as $discountCode) {
                if (isset($discountCode['code']) && $discountCode['code'] === $couponCode) {
                    $matchedDiscount = $discountCode;
                    break;
                }
            }
            if (!$matchedDiscount) return ['status' => 404, 'error' => 'Invalid coupon code'];

            $discountPercentage = $matchedDiscount['percentage'] ?? 0;
            $discountAmount = ($originalPrice * $discountPercentage) / 100;
            $discountedPrice = max(0, $originalPrice - $discountAmount);
            if ($discountPercentage == 100) {
                if ($lockType === 'course') {
                    $user = Auth::user();
                    UserCourseLock::updateOrCreate(['user_id' => $user->_id, 'course_id' => $id],['course_lock' => false]);
                } else if($lockType === 'certificate')  {
                    $enrollment = AwarenessUserService::findUserEnrollment($id);
                    if ($enrollment) {
                        $courseData = $enrollment->course_data;
                        $courseData['certificate_locked'] = false;
                        $enrollment->course_data = $courseData;
                        $enrollment->save();
                    }
                }
            }
            return ['status'=>200,'message'=>'Coupon applied successfully','data'=>['discount_percentage'=>$discountPercentage,'original_price'=>$originalPrice,'discounted_price'=>$discountedPrice,'currency'=>$currency,'discount_amount'=>$discountAmount]];

        } catch (\Exception $e) {
            Log::error('Discount coupon validation error: ' . $e->getMessage());
            return ['status' => 500, 'error' => 'Failed to validate coupon'];
        }
    }

    private static function calculateCourseCompletionDate($enrollment): string
    {
        try {
            $lessonsData = $enrollment->lessons_data;
            $latestCompletionDate = null;

            foreach ($lessonsData as $lesson) {
                if (isset($lesson['completed']) && $lesson['completed'] === true) {
                    if (isset($lesson['completed_at'])) {
                        $completionDate = $lesson['completed_at'];
                        if (!$latestCompletionDate || strtotime($completionDate) > strtotime($latestCompletionDate))$latestCompletionDate = $completionDate;
                    }
                }
            }
            if (!$latestCompletionDate) $latestCompletionDate = $enrollment->created_at;
            return $latestCompletionDate;
        } catch (\Exception $e) {
            return $enrollment->created_at;
        }
    }
}