<?php

namespace App\Http\Controllers;

use App\Helpers;
use App\Models\CertificateSettings;
use App\Models\Evaluation;
use App\Models\EvaluationCertificates;
use App\Models\EvaluationSectors;
use App\Models\FairDecisionSectors;
use App\Models\QuestionGroups;
use App\Models\QuestionMitigations;
use App\Models\Questionnaires;
use App\Models\User;
use App\Repositories\User\EvaluationRepository;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;

use Illuminate\Support\Facades\Validator;
use App\Services\NotificationService;
use App\Services\SubscriptionService;

class EvaluationController extends BaseController
{
    private $subscriptionService;

    public function __construct(SubscriptionService $subscriptionService)
    {
        $this->subscriptionService = $subscriptionService;
    }
    /**
     * Retrieve evaluation sectors and their sub-sectors.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_sectors(Request $request)
    {
        try {
            // Retrieve top-level evaluation sectors with sub-sectors using eager loading
            $sectors = EvaluationSectors::with('sub_sectors')->where('parent_id', 0)->get()->toArray();

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $sectors], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve Fair Decision evaluation sectors and their sub-sectors.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_fd_sectors(Request $request)
    {
        try {
            // Retrieve top-level Fair Decision evaluation sectors with sub-sectors using eager loading
            $sectors = FairDecisionSectors::with('sub_sectors')->where('parent_id', 0)->get()->toArray();

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $sectors], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve Single Fair Decision evaluation sector, and it's sub-sectors.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_fd_sector_single(Request $request)
    {
        try {
            // Retrieve top-level Fair Decision evaluation sectors with sub-sectors using eager loading
            $sector = FairDecisionSectors::with('sub_sectors')->where('uid', (int)$request->uid)->where('parent_id', 0)->first();

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $sector], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve evaluation question groups based on the specified domain.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_question_groups(Request $request)
    {
        try {
            // Check if a specific domain is specified in the request
            if ($request->domain == null) {
                // Retrieve question groups where the domain is null
                $groups = QuestionGroups::whereNull('domain')->get();
            } else {
                // Retrieve question groups where the domain is not null
                $groups = QuestionGroups::whereNotNull('domain')->get();
            }

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $groups], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve technical evaluation questions based on the specified criteria.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_technical_questions(Request $request)
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Fetch questions based on the specified criteria
            $questions = Questionnaires::whereIn('category', ['et', 'eta', 'eta-fd'])
                ->where(function ($q) use ($input) {
                    // Check if 'category' is set and not empty
                    if (isset($input['category']) && $input['category'] != '') {
                        $q->where('category', $input['category']);
                    }
                    // Check if 'group' is set and not empty
                    if (isset($input['group']) && $input['group'] != '') {
                        $q->where('group', $input['group']);
                    }
                    // Check if 'sector' is set and greater than 0
                    if (isset($input['sector']) && $input['sector'] > 0) {
                        $q->where('sector', (int)$input['sector']);
                    }
                    // Check if 'sub_sector' is set and greater than 0
                    if (isset($input['sub_sector']) && $input['sub_sector'] > 0) {
                        $q->where('sub_sector', (int)$input['sub_sector']);
                    }
                })
                ->get()->toArray();

            // Process each question to convert line breaks in question and option titles
            foreach ($questions as &$question) {
                $question['question'] = nl2br($question['question']);
                $question['option_1']['title'] = nl2br($question['option_1']['title']);
                $question['option_2']['title'] = nl2br($question['option_2']['title']);
                $question['option_3']['title'] = nl2br($question['option_3']['title']);
                $question['option_4']['title'] = nl2br($question['option_4']['title']);
            }

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $questions], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve non-technical evaluation questions.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_non_technical_questions(Request $request)
    {
        try {
            // Fetch non-technical questions
            $questions = Questionnaires::where('category', 'nt')->get()->toArray();

            // Process each question to convert line breaks in question and option titles to HTML format
            foreach ($questions as &$question) {
                $question['question'] = nl2br($question['question']);
                $question['option_1']['title'] = nl2br($question['option_1']['title']);
                $question['option_2']['title'] = nl2br($question['option_2']['title']);
                $question['option_3']['title'] = nl2br($question['option_3']['title']);
                $question['option_4']['title'] = nl2br($question['option_4']['title']);
            }

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $questions], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve fair decision evaluation questions.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_fd_questions(Request $request)
    {
        try {
            // Fetch fair decision questions
            $questions = Questionnaires::where('category', 'fd')->get()->toArray();

            // Process each question to convert line breaks in question and option titles to HTML format
            foreach ($questions as &$question) {
                $question['question'] = nl2br($question['question']);
                $question['option_1']['title'] = nl2br($question['option_1']['title']);
                $question['option_2']['title'] = nl2br($question['option_2']['title']);
                $question['option_3']['title'] = nl2br($question['option_3']['title']);
                $question['option_4']['title'] = nl2br($question['option_4']['title']);
            }

            // Return a JSON response with the retrieved data and a success status
            return response()->json(['status' => 200, 'data' => $questions], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Perform risk evaluation and update or create an evaluation record.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function risk_evaluation(Request $request)
    {
        try {
            // Extract input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'risk_evaluation' => 'required|array'
            ]);

            // Check for validation errors
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            $user = Auth::user();
            $evaluationData = $input['risk_evaluation'];
            
            // Get evaluation name from project or title
            $evaluationName = $evaluationData['project']['name'] ?? $evaluationData['title'] ?? 'Untitled Evaluation';

            // Check if the evaluation ID is provided in the input
            if (isset($evaluationData['_id'])) {
                // Update an existing evaluation
                $evaluation = Evaluation::where('_id', $evaluationData['_id'])
                    ->where('user_id', Auth::id())
                    ->first();

                if (!$evaluation) {
                    return response()->json(['status' => 404, 'error' => 'Evaluation not found'], 404);
                }

                // Update answers and reset the report
                $evaluation->answers = $evaluationData['answers'];
                $evaluation->report = null;
                $evaluation->save();

                // Send submission notification for updates
                NotificationService::evaluationSubmitted(
                    $user->_id,
                    $evaluationName,
                    $evaluation->_id
                );

            } else {
                // Create a new evaluation
                $evaluationData['user_id'] = Auth::id();
                $evaluationData['report'] = null;
                $evaluation = Evaluation::create($evaluationData);

                // Send submission notification for new evaluations
                NotificationService::evaluationSubmitted(
                    $user->_id,
                    $evaluationName,
                    $evaluation->_id
                );

                // Send welcome notification if this is user's first evaluation
                $userEvaluationCount = Evaluation::where('user_id', $user->_id)->count();
                if ($userEvaluationCount === 1) {
                    NotificationService::create(
                        $user->_id,
                        'First Evaluation Submitted!',
                        "Great job on submitting your first evaluation! Your risk analysis journey begins now.",
                        'milestone',
                        "/portal/evaluation/report/{$evaluation->_id}",
                        ['milestone' => 'first_evaluation']
                    );
                }
            }

            // Return a JSON response with the updated or created evaluation data and a success status
            return response()->json(['status' => 200, 'data' => $evaluation], 200);

        } catch (\Exception $e) {
            // Send failure notification if something goes wrong
            if (isset($user) && isset($evaluationName)) {
                NotificationService::evaluationFailed(
                    $user->_id,
                    $evaluationName,
                    'System error occurred during submission'
                );
            }

            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Retrieve details of a user's evaluation based on the provided evaluation ID.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_details(Request $request)
    {
        try {
            // Extract input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'evaluation_id' => 'required'
            ]);

            // Check for validation errors
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // Retrieve the evaluation details based on the provided evaluation ID
            $evaluation = Evaluation::where('_id', $input['evaluation_id'])->first();

            // Check if the evaluation exists
            if (!$evaluation) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            // Return a JSON response with the evaluation details and a success status
            return response()->json(['status' => 200, 'evaluation' => $evaluation], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

/**
     * Retrieve the risk evaluation report for a user's evaluation based on the provided evaluation ID.
     * UPDATED VERSION WITH NOTIFICATIONS - FIXED TO PREVENT DUPLICATE NOTIFICATIONS
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_report(Request $request)
    {
        try {
            // Extract input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'evaluation_id' => 'required'
            ]);

            // Check for validation errors
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // ADDED: Get the evaluation first to check if it already has a report
            $evaluation = Evaluation::where('_id', $input['evaluation_id'])->first();
            if (!$evaluation) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            // ADDED: Check if this is a newly completed evaluation (no existing report)
            $isNewlyCompleted = !isset($evaluation->report) || $evaluation->report === null;

            // Retrieve the risk evaluation report based on the provided evaluation ID
            $riskEvaluation = EvaluationRepository::riskEvaluation($input['evaluation_id']);

            // Check if the risk evaluation exists
            if (!$riskEvaluation) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            $user = Auth::user();
            $evaluationData = $riskEvaluation['evaluation'];
            $evaluationName = $evaluationData['project']['name'] ?? $evaluationData['title'] ?? 'Evaluation';

            // MODIFIED: Only send completion notification for newly completed evaluations
            if ($isNewlyCompleted) {
                // Send completion notification after report is generated
                NotificationService::evaluationCompleted(
                    $user->_id,
                    $evaluationName,
                    $evaluationData['_id']
                );

                // Check if evaluation qualifies for certificate (No risk = 100%)
                if (isset($riskEvaluation['riskReport']['riskPercentage']['No']) && 
                    $riskEvaluation['riskReport']['riskPercentage']['No'] == 100) {
                    
                    // Send certificate ready notification
                    NotificationService::certificateReady(
                        $user->_id,
                        'evaluation',
                        $evaluationName,
                        "/api/portal/user/evaluation/certificate/{$evaluationData['_id']}"
                    );
                }
            }

            // Return a JSON response with the risk evaluation report and a success status
            return response()->json(['status' => 200, 'risk_evaluation' => $riskEvaluation], 200);

        } catch (\Exception $e) {
            // Return a JSON response with an error status and the exception message if an error occurs
            return response()->json(['status' => 500, 'error' => $e->getMessage(), 'line' => $e->getLine()], 200);
        }
    }
    
    /**
     * Generate and display the certificate for a user's evaluation based on the provided evaluation ID.
     * UPDATED VERSION WITH NOTIFICATIONS
     *
     * @param \Illuminate\Http\Request $request
     * @param string $evaluation_id
     * @return mixed
     */
    public function user_evaluation_certificate(Request $request, $evaluation_id)
    {
        try {
            $certificate = 0;
            $user = Auth::user();

            // Retrieve risk evaluation information based on the provided evaluation ID
            $riskEvaluation = Evaluation::where('_id', $evaluation_id)->first();

            // Check if risk evaluation exists and convert it to an array
            if ($riskEvaluation != null) {
                $riskEvaluation = $riskEvaluation->toArray();
            }

            // Check if the risk evaluation has a report and a riskPercentage section
            if (isset($riskEvaluation['report']) && isset($riskEvaluation['report']['riskPercentage'])) {
                // Check if the riskPercentage section has a 'No' key with a value of 100
                if (isset($riskEvaluation['report']['riskPercentage']['No']) && $riskEvaluation['report']['riskPercentage']['No'] == 100) {
                    $certificate = 1;
                }
            }

            // Generate and display the certificate if it meets the criteria
            if ($certificate == 1) {
                // Check if the user has a premium subscription
$activeSubscriptionData = $this->subscriptionService->fetchActiveSubscriptionData($user->_id);

// Check if user has proper diagnosis access based on evaluation category
$hasAccess = false;
if ($activeSubscriptionData && $activeSubscriptionData['package']) {
    $package = $activeSubscriptionData['package'];
    
    // Check based on evaluation category
    $category = $riskEvaluation['category'] ?? null;
    
    if (in_array($category, ['fd', 'eta-fd'])) {
        // Fair Decision Analysis categories - check fair_decision_analysis.includes_diagnosis
        $hasAccess = isset($package['fair_decision_analysis']) && 
                    $package['fair_decision_analysis']['status'] && 
                    $package['fair_decision_analysis']['includes_diagnosis'];
    } else {
        // Risk Evaluation categories (et, eta, nt) - check risk_evaluation.includes_diagnosis
        $hasAccess = isset($package['risk_evaluation']) && 
                    $package['risk_evaluation']['status'] && 
                    $package['risk_evaluation']['includes_diagnosis'];
    }
}
                if ($hasAccess) {
                    // Populate additional data for the certificate
                    $riskEvaluation['user'] = User::where('_id', $riskEvaluation['user_id'])->first();
                    $riskEvaluation['cert_settings'] = CertificateSettings::where('type', 'evaluation')->first();

                    // Check if certificate settings exist and convert them to an array
                    if ($riskEvaluation['cert_settings'] != null) {
                        $riskEvaluation['cert_settings'] = $riskEvaluation['cert_settings']->toArray();
                        $riskEvaluation['cert_settings']['description_letter'] = str_replace('[--Evaluation--]', '<strong>' . $riskEvaluation['project']['name'] . '</strong>', $riskEvaluation['cert_settings']['description_letter']);
                        $riskEvaluation['cert_settings']['description_letter'] = str_replace('[--Date--]', '<strong>' . date('d M, Y') . '</strong>', $riskEvaluation['cert_settings']['description_letter']);
                    }

                    // Create the 'certificate' directory if it doesn't exist
                    if (!file_exists(public_path('storage/media/certificate'))) {
                        mkdir(public_path('storage/media/certificate'), 0777, true);
                    }

                    // Generate the PDF certificate
                    $pdf = Pdf::loadView('pdf.certificate_evaluation', $riskEvaluation);
                    $pdf->setPaper('a3', 'landscape');

                    // Define the PDF name and path
                    $pdfName = 'Certificate_of_Evaluation_' . $evaluation_id . '.pdf';
                    $pdfPath = public_path('storage/media/certificate/' . $pdfName);
                    $pdf->save($pdfPath);

                    // Check if an EvaluationCertificate record already exists for the evaluation ID
                    $EvaluationCertificate = EvaluationCertificates::where('evaluation_id', $evaluation_id)->first();

                    // Create a new EvaluationCertificate record if none exists
                    if ($EvaluationCertificate == null) {
                        EvaluationCertificates::create([
                            'evaluation_id' => $evaluation_id,
                            'full_name' => $user->name,
                            'email' => $user->email,
                            'file_path' => $pdfName
                        ]);

                        // Send certificate downloaded notification
                        $evaluationName = $riskEvaluation['project']['name'] ?? $riskEvaluation['title'] ?? 'Evaluation';
                        NotificationService::create(
                            $user->_id,
                            'Certificate Downloaded',
                            "Your certificate for '{$evaluationName}' has been successfully downloaded.",
                            'certificate_downloaded',
                            null,
                            ['evaluation_id' => $evaluation_id]
                        );
                    }

                    // Return the generated PDF for streaming
                    return response()->file($pdfPath, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="' . $pdfName . '"'
                    ]);
                } else {
                    // Send upgrade notification for free users
                    NotificationService::create(
                        $user->_id,
                        'Upgrade Required',
                        'Upgrade to Premium to download your evaluation certificate and unlock advanced features.',
                        'upgrade_required',
                        '/subscribe',
                        ['feature' => 'certificate_download']
                    );

                    return "This request is invalid for Free Users!";
                }
            } else {
                return "Invalid Request! No Certificate Found.";
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Delete a user's evaluation based on the provided evaluation ID.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_delete(Request $request)
    {
        try {
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'evaluation_id' => 'required'
            ]);

            // Check for validation failures and return an error response if needed
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // Delete the evaluation based on the provided evaluation ID
            Evaluation::where('_id', $request->evaluation_id)->delete();

            // Return a success response after successful deletion
            return response()->json(['status' => 200, 'msg' => 'Evaluation has been deleted successfully.'], 200);
        } catch (\Exception $e) {
            // Return an error response for any exceptions that occur
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Get details of a single question from the user's evaluation.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_question_single(Request $request)
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'group' => 'required',
                'q_index' => 'required',
                'evaluation_id' => 'required',
            ]);

            // Check for validation failures and return an error response if needed
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // Retrieve the user's evaluation based on the provided evaluation ID
            $evaluation = Evaluation::where('_id', $request->evaluation_id)->first();

            // Extract group-specific answers based on the provided group
            if ($input['group'] == 'eta') {
                if ($evaluation->evaluation_sub_sector != null) {
                    $groupAnswers = $evaluation->answers['domain_' . $evaluation->evaluation_sector . '_' . $evaluation->evaluation_sub_sector] ?? null;
                } else {
                    $groupAnswers = $evaluation->answers['domain_' . $evaluation->evaluation_sector] ?? null;
                }
            } else if ($input['group'] == 'eta-fd') {

                $groupAnswers = $evaluation->answers[$input['fd_index']] ?? null;

            } elseif ($input['group'] == 'nt') {
                $groupAnswers = $evaluation->answers['nt'] ?? null;
            } elseif ($input['group'] == 'fd') {
                $groupAnswers = $evaluation->answers['fd'] ?? null;
            } else {
                $groupAnswers = $evaluation->answers['domain_' . $input['group']] ?? null;
            }

            // Check if group-specific answers are available
            if ($groupAnswers == null) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            // Extract question index and related information
            $qIndex = str_replace('q', '', $input['q_index']) - 1;
            $qIds = [];
            foreach ($groupAnswers as $qUid => $groupAnswer) {
                $qIds[] = substr($qUid, 0, strpos($qUid, "_"));
            }
            $qIds = array_values(array_unique($qIds));
            $qId = $qIds[$qIndex];

            // Retrieve the details of the question based on the extracted question ID
            $question = Questionnaires::where('_id', $qId)->first();

            // Convert the question details to an array for response
            if ($question != null) {
                $question = $question->toArray();
            }

            // Extract and attach answers to the question details
            foreach ($groupAnswers as $qUid => $groupAnswer) {
                if ($qUid == $qId . '_q1') {
                    $question['option_1']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q2') {
                    $question['option_2']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q3') {
                    $question['option_3']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q4') {
                    $question['option_4']['answer'] = $groupAnswer;
                }
            }

            // Return the question details along with answers in the response
            return response()->json(['status' => 200, 'data' => $question], 200);
        } catch (\Exception $e) {
            // Return an error response for any exceptions that occur
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }

    /**
     * Get details of a single question from the user's evaluation for ChatGPT interaction.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_question_single_chatGPT(Request $request)
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                '_id' => 'required',
                'evaluation_id' => 'required',
                'risk' => 'required',
            ]);

            // Check for validation failures and return an error response if needed
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // Retrieve the details of the question based on the provided question ID
            $question = Questionnaires::where('_id', $request->_id)->first();

            // Retrieve the user's evaluation based on the provided evaluation ID
            $evaluation = Evaluation::where('_id', $request->evaluation_id)->first();

            // Handle specific sectors and sub-sectors for 'eta' and 'eta-fd' categories
            if ($question->category == 'eta') {
                $evaluation['sector'] = EvaluationSectors::where('parent_id', 0)->where('uid', (int)$evaluation->evaluation_sector)->first();
                $evaluation['sub_sector'] = EvaluationSectors::where('parent_id', (int)$evaluation->evaluation_sector)->where('uid', $evaluation->evaluation_sub_sector)->first();
            } else if ($question->category == 'eta-fd') {
                $evaluation['sector'] = FairDecisionSectors::where('parent_id', 0)->where('uid', (int)$evaluation->evaluation_sector)->first();
                $evaluation['sub_sector'] = FairDecisionSectors::where('parent_id', (int)$evaluation->evaluation_sector)->where('uid', $evaluation->evaluation_sub_sector)->first();
            }

            // Extract group-specific answers based on the question's category
            if ($question->category == 'eta') {
                if ($evaluation->evaluation_sub_sector != null) {
                    $groupAnswers = $evaluation->answers['domain_' . $evaluation->evaluation_sector . '_' . $evaluation->evaluation_sub_sector] ?? null;
                } else {
                    $groupAnswers = $evaluation->answers['domain_' . $evaluation->evaluation_sector] ?? null;
                }
            } else if ($question->category == 'eta-fd') {
                $groupAnswers = $evaluation->answers[$input['fd_index']] ?? null;
            } elseif ($question->category == 'nt') {
                $groupAnswers = $evaluation->answers['nt'] ?? null;
            } elseif ($question->category == 'fd') {
                $groupAnswers = $evaluation->answers['fd'] ?? null;
            } else {
                $group = QuestionGroups::where('title', $question->group)->first();
                $groupAnswers = $evaluation->answers['domain_' . $group->uid] ?? null;
            }

            // Check if group-specific answers are available
            if ($groupAnswers == null) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            // Convert the question details to an array for response
            if ($question != null) {
                $question = $question->toArray();
            }

            // Extract and attach answers to the question details
            $qId = $question['_id'];
            foreach ($groupAnswers as $qUid => $groupAnswer) {
                if ($qUid == $qId . '_q1') {
                    $question['option_1']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q2') {
                    $question['option_2']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q3') {
                    $question['option_3']['answer'] = $groupAnswer;
                }
                if ($qUid == $qId . '_q4') {
                    $question['option_4']['answer'] = $groupAnswer;
                }
            }

            $question['mitigation'] = QuestionMitigations::where('q_id', $qId)->where('evaluation_id', $request->evaluation_id)->where('user_id', Auth::id())->first();
            if ($question['mitigation'] == null && $input['risk'] != 'No') {
                    $questionGPT = 'I am using a Risk evaluation system for AI systems. ';
                    if ($question['category'] == 'eta' || $question['category'] == 'eta-fd') {
                        $questionGPT .= 'I did make an evaluation where my technology uses in ' . $evaluation['sector']->title . '. domain falls under the ';
                    } elseif ($question['category'] == 'nt') {
                        $questionGPT .= 'I did make an evaluation as non technology uses falls under the ';
                    } else {
                        $questionGPT .= 'I did make an evaluation as technology uses falls under the ';
                    }
                    if ($question['category'] == 'eta' || $question['category'] == 'nt' || $question['category'] == 'fd') {
                        $questionGPT .= $evaluation['report']['risk_report']['questionRiskLevel'][$input['q_index']];
                    } else if ($question['category'] == 'eta-fd') {
                        $questionGPT .= $evaluation['report']['sections'][$evaluation['sub_sector']->uid - 1]['risk_report']['questionRiskLevel'][$input['q_index']];
                    } else {
                        $questionGPT .= $evaluation['report']['sections'][$group->uid - 1]['risk_report']['questionRiskLevel'][$input['q_index']];
                    }
                    $questionGPT .= ' Risk level. ';
                    if ($question['option_1']['title'] != null) {
                        $questionGPT .= 'Firstly, for ';
                        $questionGPT .= $question['option_1']['title'];
                        $questionGPT .= 'I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($question['option_1']['answer']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_1']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if ($question['option_2']['title'] != null) {
                        $questionGPT .= 'Secondly, for ';
                        $questionGPT .= $question['option_2']['title'];
                        $questionGPT .= 'I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($question['option_2']['answer']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_2']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if ($question['option_3']['title'] != null) {
                        $questionGPT .= 'Thirdly, for ';
                        $questionGPT .= $question['option_3']['title'];
                        $questionGPT .= 'I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($question['option_3']['answer']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_3']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if ($question['category'] == 'eta' || $question['category'] == 'nt' || $question['category'] == 'fd') {
                        $questionGPT .= ' Tell me why the risk level for this section is ' . $evaluation['report']['risk_report']['questionRiskLevel'][$input['q_index']] . ' and what is the mitigation strategies? ';
                    } else if ($question['category'] == 'eta-fd') {
                        $questionGPT .= ' Tell me why the risk level for this section is ' . $evaluation['report']['sections'][$evaluation['sub_sector']->uid - 1]['risk_report']['questionRiskLevel'][$input['q_index']] . ' and what is the mitigation strategies? ';
                    } else {
                        $questionGPT .= ' Tell me why the risk level for this section is ' . $evaluation['report']['sections'][$group->uid - 1]['risk_report']['questionRiskLevel'][$input['q_index']] . ' and what is the mitigation strategies? ';
                    }
                    $chatGPT = Helpers::askChatGPT($questionGPT);
                    $question['mitigation'] = QuestionMitigations::create([
                        'q_id' => $qId,
                        'evaluation_id' => $request->evaluation_id,
                        'user_id' => Auth::id(),
                        'mitigation' => $chatGPT
                    ]);
            }

            // Return the question details along with answers and mitigation in the response
            return response()->json(['status' => 200, 'data' => $question], 200);
        } catch (\Exception $e) {
            // Return an error response for any exceptions that occur
            return response()->json(['status' => 500, 'error' => $e->getMessage(), 'line' => $e->getLine()], 200);
        }
    }

    /**
     * Update user's answers for a single domain in their evaluation.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user_evaluation_question_single_update(Request $request)
    {
        try {
            // Retrieve input data from the request
            $input = $request->input();

            // Validate the input data
            $validator = Validator::make($input, [
                'answers' => 'required',
                'domain' => 'required',
                'evaluation_id' => 'required',
            ]);

            // Check for validation failures and return an error response if needed
            if ($validator->fails()) {
                return response()->json(['status' => 500, 'error' => $validator->errors()], 200);
            }

            // Retrieve the user's evaluation based on the provided evaluation ID and user ID
            $evaluation = Evaluation::where('_id', $request->evaluation_id)->where('user_id', Auth::id())->first();

            // Check if the evaluation is valid
            if ($evaluation == null) {
                return response()->json(['status' => 500, 'error' => ['Invalid Request!']], 200);
            }

            // Convert the evaluation details to an array
            $evaluation = $evaluation->toArray();

            // Update answers based on the domain type
            if ($input['domain'] == 'domain_eta') {
                if (isset($evaluation['answers'])) {
                    $domainEta = 'domain_' . $evaluation['evaluation_sector'];
                    if ($evaluation['evaluation_sub_sector'] != null) {
                        $domainEta .= '_' . $evaluation['evaluation_sub_sector'];
                    }
                    if (isset($evaluation['answers'][$domainEta])) {
                        foreach ($input['answers'] as $q => $answer) {
                            if (isset($evaluation['answers'][$domainEta][$q])) {
                                $evaluation['answers'][$domainEta][$q] = $answer;
                            }
                        }
                    }
                }
            } else if ($input['domain'] == 'eta-fd') {
                if (isset($evaluation['answers'])) {
                    $domainEta = $input['fd_index'];
                    if (isset($evaluation['answers'][$domainEta])) {
                        foreach ($input['answers'] as $q => $answer) {
                            if (isset($evaluation['answers'][$domainEta][$q])) {
                                $evaluation['answers'][$domainEta][$q] = $answer;
                            }
                        }
                    }
                }
            } else {
                if (isset($evaluation['answers'])) {
                    if (isset($evaluation['answers'][$input['domain']])) {
                        foreach ($input['answers'] as $q => $answer) {
                            if (isset($evaluation['answers'][$input['domain']][$q])) {
                                $evaluation['answers'][$input['domain']][$q] = $answer;
                            }
                        }
                    }
                }
            }

            // Update the evaluation with the modified answers and report
            Evaluation::where('_id', $request->evaluation_id)->update([
                'answers' => $evaluation['answers'],
                'report' => $evaluation['report']
            ]);

            // Return a success response
            return response()->json(['status' => 200, 'msg' => 'Answer has been updated successfully'], 200);
        } catch (\Exception $e) {
            // Return an error response for any exceptions that occur
            return response()->json(['status' => 500, 'error' => $e->getMessage()], 200);
        }
    }
    /**
 * Enhanced risk evaluation with regulatory context
 */
public function risk_evaluation_enhanced(Request $request)
{
    $input = $request->all();
    $user_id = Auth::id();
    
    // Validate required fields
    $validator = Validator::make($input, [
        'title' => 'required|string|max:255',
        'desc' => 'required|string|max:500',
        'ai_system_type' => 'required|string',
        'operating_region' => 'required|string',
        'decision_type' => 'required|string',
        'customer_facing' => 'required|string',
        'category' => 'required|string|in:et,eta,nt,fd,eta-fd'
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => false,
            'message' => 'Validation failed',
            'errors' => $validator->errors()
        ], 422);
    }

    try {
        // Calculate risk multiplier based on regulatory context
        $risk_multiplier = $this->calculateRiskMultiplier($input);
        
        // Create evaluation with enhanced data
        $evaluation = new Evaluation();
        $evaluation->user_id = $user_id;
        $evaluation->title = $input['title'];
        $evaluation->desc = $input['desc'];
        $evaluation->category = $input['category'];
        
        // New enhanced fields
        $evaluation->ai_system_type = $input['ai_system_type'];
        $evaluation->operating_region = $input['operating_region'];
        $evaluation->decision_type = $input['decision_type'];
        $evaluation->customer_facing = $input['customer_facing'];
        $evaluation->risk_multiplier = $risk_multiplier;
        
        // Existing fields
        if (isset($input['evaluation_sector'])) {
            $evaluation->evaluation_sector = $input['evaluation_sector'];
        }
        if (isset($input['evaluation_sub_sector'])) {
            $evaluation->evaluation_sub_sector = $input['evaluation_sub_sector'];
        }
        
        $evaluation->answers = $input['answers'] ?? [];
        $evaluation->save();

        return response()->json([
            'status' => true,
            'message' => 'Evaluation created successfully',
            'data' => $evaluation
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Error creating evaluation: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Calculate risk multiplier based on regulatory context
 */
private function calculateRiskMultiplier($input)
{
    $multiplier = 1.0;
    
    // EU AI Act multiplier
    if ($input['operating_region'] === 'europe') {
        if ($input['decision_type'] === 'automatic') {
            $multiplier += 0.5; // High-risk AI system
        } elseif ($input['decision_type'] === 'human_review') {
            $multiplier += 0.2; // Limited risk AI system
        }
    }
    
    // AI system type multiplier
    if ($input['ai_system_type'] === 'autonomous') {
        $multiplier += 0.3;
    } elseif ($input['ai_system_type'] === 'computer_vision') {
        $multiplier += 0.2;
    }
    
    // Customer facing multiplier
    if ($input['customer_facing'] === 'direct') {
        $multiplier += 0.1;
    }
    
    return round($multiplier, 2);
}

/**
 * Get regulatory compliance status
 */
public function regulatory_compliance_status(Request $request)
{
    $input = $request->all();
    $evaluation_id = $input['evaluation_id'];
    
    try {
        $evaluation = Evaluation::where('user_id', Auth::id())
                               ->where('_id', $evaluation_id)
                               ->first();
        
        if (!$evaluation) {
            return response()->json([
                'status' => false,
                'message' => 'Evaluation not found'
            ], 404);
        }
        
        $compliance = $this->generateComplianceStatus($evaluation);
        
        return response()->json([
            'status' => true,
            'data' => $compliance
        ]);
        
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Error getting compliance status: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Generate compliance status based on evaluation
 */
private function generateComplianceStatus($evaluation)
{
    $compliance = [];
    $risk_level = $evaluation->report['finalRiskLevel'] ?? 'Unknown';
    
    // EU AI Act compliance
    if ($evaluation->operating_region === 'europe') {
        $euCompliance = [
            'regulation' => 'EU AI Act',
            'applicable' => true
        ];
        
        switch ($risk_level) {
            case 'High':
                $euCompliance['status'] = 'non_compliant';
                $euCompliance['requirements'] = [
                    'Conformity assessment required',
                    'CE marking needed',
                    'Risk management system',
                    'Data governance measures'
                ];
                break;
            case 'Limited':
                $euCompliance['status'] = 'partial_compliant';
                $euCompliance['requirements'] = [
                    'Transparency obligations',
                    'Human oversight',
                    'User information requirements'
                ];
                break;
            default:
                $euCompliance['status'] = 'compliant';
                $euCompliance['requirements'] = [
                    'Best practices recommended',
                    'Monitor for changes'
                ];
        }
        
        $compliance[] = $euCompliance;
    }
    
    // GDPR compliance
    if ($evaluation->customer_facing !== 'internal') {
        $compliance[] = [
            'regulation' => 'GDPR',
            'applicable' => true,
            'status' => 'requires_review',
            'requirements' => [
                'Data protection impact assessment',
                'Lawful basis for processing',
                'User consent mechanisms',
                'Data subject rights'
            ]
        ];
    }
    
    // Industry-specific compliance
    $compliance[] = $this->getIndustryCompliance($evaluation);
    
    return $compliance;
}

/**
 * Get industry-specific compliance requirements
 */
private function getIndustryCompliance($evaluation)
{
    $sector = $evaluation->evaluation_sector ?? null;
    
    $industryCompliance = [
        'regulation' => 'Industry Standards',
        'applicable' => true,
        'status' => 'compliant'
    ];
    
    // Healthcare specific
    if ($sector && isset($sector['title']) && 
        str_contains(strtolower($sector['title']), 'health')) {
        $industryCompliance['requirements'] = [
            'HIPAA compliance (US)',
            'Medical device regulations',
            'Clinical validation required',
            'Healthcare professional oversight'
        ];
        if ($evaluation->ai_system_type === 'chatbots') {
            $industryCompliance['status'] = 'requires_review';
        }
    }
    // Financial services
    elseif ($sector && isset($sector['title']) && 
            (str_contains(strtolower($sector['title']), 'financ') || 
             str_contains(strtolower($sector['title']), 'bank'))) {
        $industryCompliance['requirements'] = [
            'Financial regulations compliance',
            'Algorithm auditing',
            'Fair lending practices',
            'Risk management frameworks'
        ];
    }
    // Default industry standards
    else {
        $industryCompliance['requirements'] = [
            'AI ethics guidelines',
            'Bias monitoring',
            'Transparency measures',
            'Regular auditing'
        ];
    }
    
    return $industryCompliance;
}

/**
 * Generate priority actions based on evaluation results
 */
public function generate_priority_actions(Request $request)
{
    $input = $request->all();
    $evaluation_id = $input['evaluation_id'];
    
    try {
        $evaluation = Evaluation::where('user_id', Auth::id())
                               ->where('_id', $evaluation_id)
                               ->first();
        
        if (!$evaluation) {
            return response()->json([
                'status' => false,
                'message' => 'Evaluation not found'
            ], 404);
        }
        
        $actions = $this->generatePriorityActions($evaluation);
        
        return response()->json([
            'status' => true,
            'data' => $actions
        ]);
        
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Error generating actions: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Generate priority actions based on evaluation
 */
private function generatePriorityActions($evaluation)
{
    $actions = [];
    $risk_level = $evaluation->report['finalRiskLevel'] ?? 'Unknown';
    $ai_type = $evaluation->ai_system_type;
    $region = $evaluation->operating_region;
    
    // High priority actions for high/limited risk
    if (in_array($risk_level, ['High', 'Limited'])) {
        $actions[] = [
            'title' => 'Implement Bias Monitoring System',
            'priority' => 'High',
            'timeline' => '4-6 weeks',
            'effort' => 'Medium',
            'description' => 'Set up automated bias detection across different user demographics and use cases.',
            'compliance' => $region === 'europe' ? 'Required for EU AI Act compliance' : 'Industry best practice',
            'category' => 'bias_fairness'
        ];
    }
    
    // EU-specific actions
    if ($region === 'europe' && in_array($risk_level, ['High', 'Limited'])) {
        $actions[] = [
            'title' => 'Add AI Transparency Notices',
            'priority' => 'High',
            'timeline' => '2-3 weeks',
            'effort' => 'Low',
            'description' => 'Add clear notices that users are interacting with AI systems.',
            'compliance' => 'EU AI Act transparency requirement',
            'category' => 'transparency'
        ];
    }
    
    // AI type specific actions
    if ($ai_type === 'chatbots') {
        $actions[] = [
            'title' => 'Human Escalation Process',
            'priority' => 'Medium',
            'timeline' => '6-8 weeks',
            'effort' => 'Medium',
            'description' => 'Create clear pathways for users to escalate to human agents when needed.',
            'compliance' => 'Customer service best practice',
            'category' => 'human_oversight'
        ];
    }
    
    if ($ai_type === 'autonomous') {
        $actions[] = [
            'title' => 'Safety Monitoring System',
            'priority' => 'High',
            'timeline' => '8-12 weeks',
            'effort' => 'High',
            'description' => 'Implement real-time safety monitoring and emergency stop mechanisms.',
            'compliance' => 'Critical for autonomous systems',
            'category' => 'safety'
        ];
    }
    
    // Data governance action
    if ($evaluation->customer_facing !== 'internal') {
        $actions[] = [
            'title' => 'Data Governance Review',
            'priority' => 'Medium',
            'timeline' => '4-6 weeks',
            'effort' => 'Medium',
            'description' => 'Review data collection, storage, and processing practices for compliance.',
            'compliance' => 'GDPR and data protection requirements',
            'category' => 'data_governance'
        ];
    }
    
    return $actions;
}
/**
 * Get available AI system types
 */
public function get_ai_system_types()
{
    $aiTypes = [
        [
            'id' => 'chatbots',
            'title' => 'Chatbots/AI Assistants',
            'description' => 'Conversational AI systems that interact with users',
            'examples' => [
                'Customer service chatbots',
                'Internal Q&A systems',
                'Virtual assistants',
                'Support ticket automation'
            ],
            'risk_factors' => ['bias_in_responses', 'content_safety', 'privacy']
        ],
        [
            'id' => 'predictive',
            'title' => 'Predictive Analytics',
            'description' => 'AI systems that analyze data to predict outcomes',
            'examples' => [
                'Sales forecasting',
                'Risk scoring systems',
                'Recommendation engines',
                'Demand prediction'
            ],
            'risk_factors' => ['algorithmic_bias', 'data_quality', 'fairness']
        ],
        [
            'id' => 'computer_vision',
            'title' => 'Computer Vision',
            'description' => 'AI systems that process visual information',
            'examples' => [
                'Image recognition',
                'Quality control inspection',
                'Medical imaging analysis',
                'Security surveillance'
            ],
            'risk_factors' => ['facial_recognition_bias', 'privacy', 'accuracy']
        ],
        [
            'id' => 'autonomous',
            'title' => 'Autonomous Systems',
            'description' => 'AI systems that operate independently',
            'examples' => [
                'Autonomous vehicles',
                'Industrial robots',
                'Automated trading systems',
                'Smart building controls'
            ],
            'risk_factors' => ['safety_critical', 'accountability', 'human_oversight']
        ],
        [
            'id' => 'data_analysis',
            'title' => 'Data Analysis Tools',
            'description' => 'AI systems that process datasets for insights',
            'examples' => [
                'Business intelligence tools',
                'Pattern detection systems',
                'Market analysis platforms',
                'Research analytics'
            ],
            'risk_factors' => ['data_privacy', 'analytical_bias', 'interpretation']
        ],
        [
            'id' => 'not_sure',
            'title' => 'Not Sure',
            'description' => 'Need help identifying your AI system type',
            'examples' => [
                'Multiple AI components',
                'Complex integrated systems',
                'Custom AI solutions',
                'Need expert guidance'
            ],
            'risk_factors' => ['requires_classification']
        ]
    ];

    return response()->json([
        'status' => true,
        'data' => $aiTypes
    ]);
}

/**
 * Get regulatory regions and their requirements
 */
public function get_regulatory_regions()
{
    $regions = [
        [
            'id' => 'europe',
            'title' => 'Europe (EU)',
            'description' => 'EU AI Act and GDPR apply',
            'regulations' => ['EU AI Act', 'GDPR', 'National AI Laws'],
            'risk_multiplier' => 1.2,
            'compliance_requirements' => [
                'Transparency obligations',
                'Human oversight',
                'Risk management systems',
                'Conformity assessments (high-risk AI)'
            ]
        ],
        [
            'id' => 'usa',
            'title' => 'United States',
            'description' => 'Federal and state AI regulations',
            'regulations' => ['Federal AI Guidelines', 'State Regulations', 'Sector-specific Rules'],
            'risk_multiplier' => 1.0,
            'compliance_requirements' => [
                'Algorithm auditing',
                'Bias testing',
                'Consumer protection',
                'Industry-specific compliance'
            ]
        ],
        [
            'id' => 'global',
            'title' => 'Global/Multiple Regions',
            'description' => 'Multiple regulatory frameworks apply',
            'regulations' => ['International Standards', 'Multi-jurisdictional Compliance'],
            'risk_multiplier' => 1.3,
            'compliance_requirements' => [
                'Cross-border data protection',
                'Multiple regulatory compliance',
                'International standards adherence',
                'Complex legal frameworks'
            ]
        ],
        [
            'id' => 'other',
            'title' => 'Other Regions',
            'description' => 'Local and emerging regulations',
            'regulations' => ['Local AI Laws', 'Emerging Frameworks'],
            'risk_multiplier' => 1.0,
            'compliance_requirements' => [
                'Local compliance requirements',
                'Emerging regulation monitoring',
                'Best practice implementation'
            ]
        ]
    ];

    return response()->json([
        'status' => true,
        'data' => $regions
    ]);
}

/**
 * Get regulatory requirements based on context
 */
public function get_regulatory_requirements(Request $request)
{
    $input = $request->all();
    
    $requirements = [];
    $region = $input['operating_region'] ?? null;
    $aiType = $input['ai_system_type'] ?? null;
    $decisionType = $input['decision_type'] ?? null;
    $customerFacing = $input['customer_facing'] ?? null;
    
    // EU AI Act requirements
    if ($region === 'europe') {
        $euRequirements = [
            'regulation' => 'EU AI Act',
            'classification' => $this->getEuAiActClassification($decisionType, $aiType),
            'requirements' => $this->getEuAiActRequirements($decisionType, $aiType, $customerFacing)
        ];
        $requirements[] = $euRequirements;
    }
    
    // GDPR requirements
    if ($customerFacing !== 'internal') {
        $gdprRequirements = [
            'regulation' => 'GDPR',
            'classification' => 'Applicable',
            'requirements' => [
                'Lawful basis for data processing',
                'User consent mechanisms', 
                'Data subject rights implementation',
                'Data protection by design',
                'Privacy impact assessments'
            ]
        ];
        $requirements[] = $gdprRequirements;
    }
    
    // Industry-specific requirements
    $industryRequirements = $this->getIndustryRequirements($input);
    if (!empty($industryRequirements)) {
        $requirements[] = $industryRequirements;
    }
    
    return response()->json([
        'status' => true,
        'data' => $requirements
    ]);
}

/**
 * Get EU AI Act classification
 */
private function getEuAiActClassification($decisionType, $aiType)
{
    if ($decisionType === 'automatic') {
        return 'High Risk';
    } elseif ($decisionType === 'human_review') {
        return 'Limited Risk';
    } elseif ($aiType === 'autonomous') {
        return 'High Risk';
    } else {
        return 'Minimal Risk';
    }
}

/**
 * Get EU AI Act requirements
 */
private function getEuAiActRequirements($decisionType, $aiType, $customerFacing)
{
    $requirements = [];
    
    if ($decisionType === 'automatic' || $aiType === 'autonomous') {
        $requirements = [
            'Conformity assessment required',
            'CE marking and registration',
            'Risk management system',
            'Data governance measures',
            'Human oversight mechanisms',
            'Accuracy and robustness requirements',
            'Transparency and user information'
        ];
    } elseif ($decisionType === 'human_review' || $customerFacing === 'direct') {
        $requirements = [
            'Transparency obligations',
            'Clear user information',
            'Human oversight where appropriate',
            'Basic risk management'
        ];
    } else {
        $requirements = [
            'Best practices recommended',
            'Voluntary compliance measures',
            'Monitor for regulatory changes'
        ];
    }
    
    return $requirements;
}

/**
 * Get industry-specific requirements
 */
private function getIndustryRequirements($input)
{
    $sector = $input['evaluation_sector'] ?? null;
    
    if (!$sector) {
        return null;
    }
    
    // This would be enhanced based on your sectors data
    return [
        'regulation' => 'Industry Standards',
        'classification' => 'Sector-specific',
        'requirements' => [
            'Industry-specific compliance',
            'Professional standards adherence',
            'Regulatory body requirements',
            'Best practice guidelines'
        ]
    ];
}

/**
 * Get enhanced evaluation report
 */
public function get_enhanced_report(Request $request)
{
    $input = $request->all();
    $evaluation_id = $input['evaluation_id'];
    
    try {
        $evaluation = Evaluation::where('user_id', Auth::id())
                               ->where('_id', $evaluation_id)
                               ->first();
        
        if (!$evaluation) {
            return response()->json([
                'status' => false,
                'message' => 'Evaluation not found'
            ], 404);
        }
        
        // Get enhanced risk evaluation
        $riskData = EvaluationRepository::riskEvaluationEnhanced($evaluation_id);
        
        // Add compliance status
        $complianceStatus = $this->generateComplianceStatus($evaluation);
        
        // Add priority actions
        $priorityActions = $this->generatePriorityActions($evaluation);
        
        // Add monitoring recommendations
        $monitoringRecommendations = $this->getMonitoringRecommendations($evaluation);
        
        $enhancedReport = [
            'evaluation' => $riskData['evaluation'],
            'riskReport' => $riskData['riskReport'],
            'complianceStatus' => $complianceStatus,
            'priorityActions' => $priorityActions,
            'monitoringRecommendations' => $monitoringRecommendations,
            'executiveSummary' => $this->generateExecutiveSummary($evaluation, $riskData['riskReport'])
        ];
        
        return response()->json([
            'status' => true,
            'data' => $enhancedReport
        ]);
        
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Error generating enhanced report: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Generate executive summary
 */
private function generateExecutiveSummary($evaluation, $riskReport)
{
    $aiType = $evaluation->ai_system_type;
    $riskLevel = $riskReport['finalRiskLevel'];
    $region = $evaluation->operating_region;
    
    $summary = [
        'ai_system_type' => $aiType,
        'overall_risk_level' => $riskLevel,
        'risk_score' => $riskReport['finalRisk'],
        'operating_region' => $region,
        'key_findings' => $this->generateKeyFindings($evaluation, $riskReport),
        'immediate_actions' => $this->getImmediateActions($evaluation, $riskLevel),
        'compliance_status' => $this->getOverallComplianceStatus($evaluation)
    ];
    
    return $summary;
}

/**
 * Generate key findings
 */
private function generateKeyFindings($evaluation, $riskReport)
{
    $findings = [];
    $riskLevel = $riskReport['finalRiskLevel'];
    
    if ($riskLevel === 'High') {
        $findings[] = 'Critical risks identified requiring immediate attention';
        $findings[] = 'Regulatory compliance gaps detected';
    } elseif ($riskLevel === 'Limited') {
        $findings[] = 'Several areas need improvement for best practices';
        $findings[] = 'Some regulatory requirements need addressing';
    } else {
        $findings[] = 'Good overall risk management practices';
        $findings[] = 'Minor improvements recommended';
    }
    
    if ($evaluation->operating_region === 'europe') {
        $findings[] = 'EU AI Act compliance requirements identified';
    }
    
    return $findings;
}

/**
 * Get immediate actions
 */
private function getImmediateActions($evaluation, $riskLevel)
{
    $actions = [];
    
    if ($riskLevel === 'High') {
        $actions[] = 'Implement bias monitoring system';
        $actions[] = 'Add transparency notices';
        $actions[] = 'Establish human oversight mechanisms';
    } elseif ($riskLevel === 'Limited') {
        $actions[] = 'Review transparency requirements';
        $actions[] = 'Enhance monitoring systems';
    }
    
    return $actions;
}

/**
 * Get overall compliance status
 */
private function getOverallComplianceStatus($evaluation)
{
    $riskLevel = $evaluation->report['finalRiskLevel'] ?? 'Unknown';
    
    if ($evaluation->operating_region === 'europe') {
        if ($riskLevel === 'High') {
            return 'Non-compliant - Requires immediate action';
        } elseif ($riskLevel === 'Limited') {
            return 'Partially compliant - Improvements needed';
        } else {
            return 'Generally compliant - Best practices recommended';
        }
    }
    
    return 'Review recommended for best practices';
}

/**
 * Get monitoring recommendations
 */
private function getMonitoringRecommendations($evaluation)
{
    $recommendations = [
        [
            'type' => 'bias_monitoring',
            'title' => 'Bias and Fairness Monitoring',
            'frequency' => 'Monthly',
            'description' => 'Track AI system performance across different demographics',
            'metrics' => ['Demographic parity', 'Equal opportunity', 'Calibration']
        ],
        [
            'type' => 'accuracy_tracking',
            'title' => 'Accuracy and Performance',
            'frequency' => 'Weekly',
            'description' => 'Monitor AI system accuracy and performance metrics',
            'metrics' => ['Precision', 'Recall', 'F1-score', 'User satisfaction']
        ],
        [
            'type' => 'compliance_review',
            'title' => 'Regulatory Compliance',
            'frequency' => 'Quarterly',
            'description' => 'Review compliance with applicable regulations',
            'metrics' => ['Regulatory changes', 'Compliance gaps', 'Required updates']
        ]
    ];
    
    // Add AI-type specific monitoring
    if ($evaluation->ai_system_type === 'chatbots') {
        $recommendations[] = [
            'type' => 'content_safety',
            'title' => 'Content Safety Monitoring',
            'frequency' => 'Daily',
            'description' => 'Monitor for inappropriate or harmful content generation',
            'metrics' => ['Safety violations', 'Content flags', 'User reports']
        ];
    }
    
    return $recommendations;
}

/**
 * Export enhanced report
 */
public function export_enhanced_report(Request $request)
{
    $input = $request->all();
    $evaluation_id = $input['evaluation_id'];
    $format = $input['format'] ?? 'pdf'; // pdf, excel, json
    
    try {
        $reportData = $this->get_enhanced_report($request)->getData(true);
        
        if (!$reportData['status']) {
            return response()->json($reportData);
        }
        
        // Generate export based on format
        switch ($format) {
            case 'pdf':
                return $this->exportToPdf($reportData['data']);
            case 'excel':
                return $this->exportToExcel($reportData['data']);
            case 'json':
                return $this->exportToJson($reportData['data']);
            default:
                return response()->json([
                    'status' => false,
                    'message' => 'Unsupported export format'
                ], 400);
        }
        
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Error exporting report: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Export to PDF (placeholder - implement with your PDF library)
 */
private function exportToPdf($data)
{
    // Implement PDF export logic
    return response()->json([
        'status' => true,
        'message' => 'PDF export not yet implemented',
        'download_url' => null
    ]);
}

/**
 * Export to Excel (placeholder - implement with your Excel library)
 */
private function exportToExcel($data)
{
    // Implement Excel export logic
    return response()->json([
        'status' => true,
        'message' => 'Excel export not yet implemented',
        'download_url' => null
    ]);
}

/**
 * Export to JSON
 */
private function exportToJson($data)
{
    $filename = 'risk_assessment_' . date('Y-m-d_H-i-s') . '.json';
    $filepath = storage_path('app/exports/' . $filename);
    
    // Ensure directory exists
    if (!file_exists(dirname($filepath))) {
        mkdir(dirname($filepath), 0755, true);
    }
    
    file_put_contents($filepath, json_encode($data, JSON_PRETTY_PRINT));
    
    return response()->download($filepath, $filename)->deleteFileAfterSend();
}

}
