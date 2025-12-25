<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Repositories\User\AwarenessRepository;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AwarenessController extends Controller
{
    public function getCourses(Request $request): JsonResponse
    {
        $rv = AwarenessRepository::getCourses($request);
        return response()->json($rv, 200);
    }

    public function getUserEnrolledCourses(Request $request): JsonResponse
    {
        $rv = AwarenessRepository::getUserEnrolledCourses($request);
        return response()->json($rv, $rv['status']);
    }

    public function getSingleCourse(Request $request, $id): JsonResponse
    {
        $rv = AwarenessRepository::getSingleCourse($request, $id);
        return response()->json($rv, 200);
    }

    public function markAsComplete(Request $request, $awareness_id, $topic_id, $lesson_id): JsonResponse
    {
        $rv = AwarenessRepository::markAsComplete( $awareness_id, $topic_id, $lesson_id);
        return response()->json($rv, 200);
    }

    public function submitQuiz(Request $request, $awareness_id, $topic_id, $lesson_id): JsonResponse
    {
        $rv = AwarenessRepository::submitQuiz($awareness_id, $topic_id, $lesson_id);
        return response()->json($rv, $rv['status']);
    }

    public function downloadCourseCertificate(Request $request, $id)
    {
        return AwarenessRepository::downloadCourseCertificate($request, $id);
    }

    public function makeBkashPayment(Request $request, $id): JsonResponse
    {
        $rv = AwarenessRepository::makeBkashPayment($request, $id);
        return response()->json($rv, $rv['status']);
    }

    public function initializeStripePayment(Request $request, $id): JsonResponse
    {
        $rv = AwarenessRepository::initializeStripePayment($request, $id);
        return response()->json($rv, $rv['status']);
    }

    public function verifyStripePayment(Request $request): JsonResponse
    {
        $rv = AwarenessRepository::verifyStripePayment($request);
        return response()->json($rv, $rv['status']);
    }

    public function validateDiscountCoupon(Request $request, $id): JsonResponse
    {
        $rv = AwarenessRepository::validateDiscountCoupon($request, $id);
        return response()->json($rv, 200);
    }
/**
 * Verify and display certificate publicly
 */
public function verifyCertificate(Request $request, $course_id, $user_id, $user_hash)
{
    try {
        // Decode the user hash to get course title
        $courseTitle = urldecode(base64_decode($user_hash));
        
        // Get the course
        $awareness = \App\Models\Awareness::where('_id', $course_id)->first();
        if (!$awareness) {
            return response()->json(['status' => 404, 'error' => 'Course not found'], 404);
        }
        
        // Verify course title matches
        if ($awareness->title !== $courseTitle) {
            return response()->json(['status' => 404, 'error' => 'Invalid certificate'], 404);
        }
        
        // Get certificate record for this specific user and course
        $certificate = \App\Models\AwarenessCertificates::where('awareness_id', $course_id)
                                                       ->where('user_id', $user_id)
                                                       ->first();
        if (!$certificate) {
            return response()->json(['status' => 404, 'error' => 'Certificate not found for this user'], 404);
        }
        
        // Return certificate verification data for the specific user
        return response()->json([
            'status' => 200,
            'verified' => true,
            'certificate' => [
                'course_title' => $awareness->title,
                'recipient_name' => $certificate->full_name,
                'issue_date' => $certificate->created_at->format('F d, Y'),
                'course_description' => $awareness->description,
                'issuer' => 'RaiDOT',
                'certificate_id' => substr($certificate->_id, 0, 8) . '...'
            ]
        ], 200);
        
    } catch (\Exception $e) {
        return response()->json(['status' => 500, 'error' => 'Invalid certificate'], 500);
    }
}
}
