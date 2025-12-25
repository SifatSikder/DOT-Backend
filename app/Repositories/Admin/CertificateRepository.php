<?php

namespace App\Repositories\Admin;

use App\Models\Awareness;
use App\Models\CertificateSettings;
use App\Models\Evaluation;
use App\Models\EvaluationCertificates;
use App\Models\WorkshopCertificates;
use App\Models\Workshops;
use App\Models\AwarenessCertificates;
use App\Models\CertificatePayment;
use App\Models\AwarenessEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use App\Services\Awareness\AwarenessCertificateService;

class CertificateRepository
{
    /**
     * Get or create evaluation certificate settings based on the provided type.
     *
     * @param \Illuminate\Http\Request $request The HTTP request instance.
     * @return array An associative array with 'status' and 'data' or 'error' keys.
     */
    public static function evaluation_certificate_settings($request): array
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'type' => 'required',
            ]);

            // Check if validation fails, return error response
            if ($validator->fails()) {
                return ['status' => 500, 'error' => $validator->errors()];
            }

            // Retrieve or create evaluation certificate settings based on the provided type
            $data = CertificateSettings::where('type', $input['type'])->first();

            if ($data == null) {
                $data = CertificateSettings::create([
                    'type' => $input['type'],
                    'certificate_logo' => null,
                    'certificate_bg' => null,
                    'participant_name_color' => '#000000',
                    'participant_name_border_color' => '#E5B145',
                    'participant_name_font_size' => '50',
                    'description_letter' => '',
                    'signature' => ''
                ]);
            }

            // Append full paths to certificate_logo and certificate_bg if they are not null
            if ($data->certificate_logo != null) {
                $data->certificate_logo_full = asset('storage/media/image/'.$data->certificate_logo);
            }
            if ($data->certificate_bg != null) {
                $data->certificate_bg_full = asset('storage/media/image/'.$data->certificate_bg);
            }

            // Return success response with the data
            return ['status' => 200, 'data' => $data];

        } catch (\Exception $e) {
            // Return error response with the exception message
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    /**
     * Update evaluation certificate settings based on the provided input.
     *
     * @param \Illuminate\Http\Request $request The HTTP request instance.
     * @return array An associative array with 'status', 'msg', or 'error' keys.
     */
    public static function evaluation_certificate_settings_update($request): array
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'type' => 'required',
                'certificate_logo' => 'required',
                'certificate_bg' => 'required',
                'participant_name_color' => 'required',
                'participant_name_border_color' => 'required',
                'participant_name_font_size' => 'required',
                'description_letter' => 'required',
                'signature' => 'required',
            ]);

            // Check if validation fails, return error response
            if ($validator->fails()) {
                return ['status' => 500, 'error' => $validator->errors()];
            }

            // Update evaluation certificate settings based on the provided type
            CertificateSettings::where('type', $input['type'])->update([
                'certificate_logo' => $input['certificate_logo'],
                'certificate_bg' => $input['certificate_bg'],
                'participant_name_color' => $input['participant_name_color'],
                'participant_name_border_color' => $input['participant_name_border_color'],
                'participant_name_font_size' => $input['participant_name_font_size'],
                'description_letter' => $input['description_letter'],
                'signature' => $input['signature']
            ]);

            // Return success response
            return ['status' => 200, 'msg' => 'Certificate settings has been updated successfully'];

        } catch (\Exception $e) {
            // Return error response with the exception message
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    /**
     * Retrieve evaluation certificates and associated information.
     *
     * @param \Illuminate\Http\Request $request The HTTP request instance.
     * @return array An associative array with 'status', 'data', or 'error' keys.
     */
    public static function evaluation_certificates($request): array
    {
        try {
            // Retrieve evaluation certificates ordered by creation date in descending order
            $data = EvaluationCertificates::orderBy('created_at', 'desc')->get()->toArray();

            // Iterate through each certificate data to enhance and format information
            foreach ($data as &$each) {
                // Retrieve project information associated with the evaluation certificate
                $each['evaluation'] = Evaluation::select('project')->where('_id', $each['evaluation_id'])->first();

                // Set the file path using the asset function
                $each['file_path'] = asset('storage/media/certificate/' . $each['file_path']);

                // Format the creation date
                $each['created_at'] = date('d M, Y', strtotime($each['created_at']));
            }

            // Return success response with the enhanced data
            return ['status' => 200, 'data' => $data];

        } catch (\Exception $e) {
            // Return error response with the exception message
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    /**
     * Retrieve participant certificates associated with workshops.
     *
     * @param \Illuminate\Http\Request $request The HTTP request instance.
     * @return array An associative array with 'status', 'data', or 'error' keys.
     */
    public static function participant_certificates($request): array
    {
        try {
            // Retrieve participant certificates ordered by creation date in descending order
            $data = WorkshopCertificates::orderBy('created_at', 'desc')->get()->toArray();

            // Iterate through each certificate data to enhance and format information
            foreach ($data as &$each) {
                // Retrieve workshop information associated with the participant certificate
                $each['workshop'] = Workshops::where('_id', $each['workshop'])->first();

                // Set the file path using the asset function
                $each['file_path'] = asset('storage/media/certificate/' . $each['file_path']);

                // Format the creation date
                $each['created_at'] = date('d M, Y', strtotime($each['created_at']));
            }

            // Return success response with the enhanced data
            return ['status' => 200, 'data' => $data];

        } catch (\Exception $e) {
            // Return error response with the exception message
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function awareness_certificates($request): array
    {
        try {
            // Retrieve participant certificates ordered by creation date in descending order
            $awarenessCertificates = AwarenessCertificates::orderBy('created_at', 'desc')->get()->toArray();

            // Iterate through each certificate data to enhance and format information
            foreach ($awarenessCertificates as &$awarenessCertificate) {
                $awarenessCertificate['awareness'] = Awareness::where('_id', $awarenessCertificate['awareness_id'])->first();
                $awarenessCertificate['file_path'] = asset('storage/media/certificate/' . $awarenessCertificate['file_path']);
                $awarenessCertificate['created_at'] = date('d M, Y', strtotime($awarenessCertificate['created_at']));
            }

            // Return success response with the enhanced data
            return ['status' => 200, 'data' => $awarenessCertificates];

        } catch (\Exception $e) {
            // Return error response with the exception message
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function certificate_payments($request): array
    {
        try {
            $payments = CertificatePayment::with(['user', 'course', 'enrollment'])->orderBy('created_at', 'desc')->get();
            return ['status' => 200, 'data' => $payments];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function giveCertificateAccess($request): array
    {
        try {
            $enrollmentId = $request->input('enrollment_id');
            $enrollment = AwarenessEnrollment::find($enrollmentId);
            if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found'];

            $courseData = $enrollment->course_data;
            $courseData['certificate_locked'] = false;
            $enrollment->course_data = $courseData;
            $enrollment->save();

            return ['status' => 200, 'message' => 'Certificate access granted successfully'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function revokeCertificateAccess($request): array
    {
        try {
            $enrollmentId = $request->input('enrollment_id');
            $enrollment = AwarenessEnrollment::find($enrollmentId);
            if (!$enrollment) return ['status' => 404, 'error' => 'Enrollment not found'];

            $courseData = $enrollment->course_data;
            $courseData['certificate_locked'] = true;
            $enrollment->course_data = $courseData;
            $enrollment->save();

            return ['status' => 200, 'message' => 'Certificate access revoked successfully'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function delete_certificate_payment($request): array
    {
        try {
            $paymentId = $request->input('payment_id');
            $payment = CertificatePayment::find($paymentId);
            if (!$payment) return ['status' => 404, 'error' => 'Payment record not found'];

            $payment->delete();

            return ['status' => 200, 'message' => 'Certificate payment deleted successfully'];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }

    public static function regenerateAllAwarenessCertificates($request): array
    {
        try {
            set_time_limit(300);
            ini_set('memory_limit', '512M');

            AwarenessCertificates::truncate();

            $regeneratedCount = 0;
            $eligibleEnrollments = [];
            $errors = [];

            $enrollments = AwarenessEnrollment::all();
            $totalEnrollments = count($enrollments);

            Log::info("Starting certificate regeneration for {$totalEnrollments} enrollments");

            foreach ($enrollments as $index => $enrollment) {
                $courseData = $enrollment->course_data;

                if (isset($courseData['certificate_eligibility']) && $courseData['certificate_eligibility'] === true) {
                    try {
                        $user = User::find($enrollment->user_id);
                        $courseId = $courseData['id'] ?? null;
                        $course = $courseId ? Awareness::find($courseId) : null;

                        if ($user && $course) {
                            $completionDate = self::calculateCourseCompletionDate($enrollment);
                            $certificate_data = AwarenessCertificateService::prepareCertificateData($user, $course, $completionDate);

                            $pdfData = AwarenessCertificateService::generateCertificatePDF($certificate_data, $course);

                            AwarenessCertificates::create([
                                'awareness_id' => $course->_id,
                                'user_id' => $user->_id,
                                'full_name' => $user->name,
                                'email' => $user->email,
                                'file_path' => $pdfData['pdfName'],
                                'created_at' => $completionDate,
                                'updated_at' => now(),
                            ]);

                            $regeneratedCount++;
                            $eligibleEnrollments[] = [
                                'user_name' => $user->name,
                                'course_name' => $course->title,
                                'completion_date' => $completionDate,
                                'pdf_file' => $pdfData['pdfName']
                            ];
                        }
                    } catch (\Exception $e) {
                        $errors[] = [
                            'user_id' => $enrollment->user_id ?? 'unknown',
                            'course_id' => $courseId ?? 'unknown',
                            'error' => $e->getMessage()
                        ];
                        Log::error("Error regenerating certificate: " . $e->getMessage());
                        continue;
                    }
                }
            }

            $message = "Successfully regenerated {$regeneratedCount} certificates based on current eligibility.";
            if ($regeneratedCount === 0) {
                $message = "No eligible enrollments found. No certificates were generated.";
            }

            if (!empty($errors)) {
                $message .= " " . count($errors) . " certificates failed to generate due to errors.";
            }

            return [
                'status' => 200,
                'message' => $message,
                'data' => [
                    'regenerated_count' => $regeneratedCount,
                    'eligible_enrollments' => $eligibleEnrollments,
                    'errors' => $errors,
                    'error_count' => count($errors)
                ]
            ];
        } catch (\Exception $e) {
            return ['status' => 500, 'error' => $e->getMessage()];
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
                        if (!$latestCompletionDate || strtotime($completionDate) > strtotime($latestCompletionDate)) $latestCompletionDate = $completionDate;
                    }
                }
            }
            if (!$latestCompletionDate) $latestCompletionDate = $enrollment->created_at;
            return $latestCompletionDate;
        } catch (\Exception $e) {
            return $enrollment->created_at;
        }
    }

    public static function regenerateSingleAwarenessCertificate($request): array
    {
        try {
            $userId = $request->user_id;
            $awarenessId = $request->awareness_id;
            if (!$userId || !$awarenessId) return ['status' => 400, 'error' => 'Missing required parameters: user_id or awareness_id'];

            $user = User::find($userId);
            $course = Awareness::find($awarenessId);
            if (!$user || !$course) return ['status' => 404, 'error' => 'User or course not found'];

            $enrollment = AwarenessEnrollment::where('user_id', $userId)->get()
                ->first(fn($enrollment) => isset($enrollment->course_data['id']) && $enrollment->course_data['id'] == $awarenessId);
            if (!$enrollment) return ['status' => 404, 'error' => 'User enrollment not found for this course'];

            $courseData = $enrollment->course_data;
            if (!isset($courseData['certificate_eligibility']) || $courseData['certificate_eligibility'] !== true)
                return ['status' => 400, 'error' => 'User is no longer eligible for certificate'];

            $completionDate = self::calculateCourseCompletionDate($enrollment);
            $existingCertificate = AwarenessCertificates::where('user_id', $userId)->where('awareness_id', $awarenessId)->first();
            $certificate_data = AwarenessCertificateService::prepareCertificateData($user, $course, $completionDate);
            $pdfData = AwarenessCertificateService::generateCertificatePDF($certificate_data, $course);

            if (!file_exists($pdfData['pdfPath']) || filesize($pdfData['pdfPath']) < 1000)
                return ['status' => 500, 'error' => 'Generated certificate file is invalid or corrupted'];

            if ($existingCertificate) {
                if ($existingCertificate->file_path && $existingCertificate->file_path !== $pdfData['pdfName']) {
                    $oldFilePath = public_path('storage/media/certificate/' . $existingCertificate->file_path);
                    if (file_exists($oldFilePath)) unlink($oldFilePath);
                }

                $updateResult = $existingCertificate->update([
                    'file_path' => $pdfData['pdfName'],
                    'full_name' => $user->name,
                    'email' => $user->email,
                    'created_at' => $completionDate,
                    'updated_at' => now(),
                ]);

                if (!$updateResult) return ['status' => 500, 'error' => 'Failed to update certificate record'];

                $message = "Certificate regenerated successfully for {$user->name}";
                $action = 'regenerated';
            } else {
                $newCertificate = AwarenessCertificates::create([
                    'awareness_id' => $course->_id,
                    'user_id' => $user->_id,
                    'full_name' => $user->name,
                    'email' => $user->email,
                    'file_path' => $pdfData['pdfName'],
                    'created_at' => $completionDate,
                    'updated_at' => now(),
                ]);

                if (!$newCertificate) return ['status' => 500, 'error' => 'Failed to create certificate record'];

                $message = "Certificate created successfully for {$user->name}";
                $action = 'created';
            }



            return [
                'status' => 200,
                'message' => $message,
                'data' => [
                    'user_name' => $user->name,
                    'course_name' => $course->title,
                    'completion_date' => $completionDate,
                    'pdf_file' => $pdfData['pdfName'],
                    'action' => $action
                ]
            ];
        } catch (\Exception $e) {
            Log::error('Error regenerating single certificate: ' . $e->getMessage());
            return ['status' => 500, 'error' => $e->getMessage()];
        }
    }
}
