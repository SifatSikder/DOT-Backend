<?php

namespace App\Repositories\User;

use App\Helpers;
use App\Models\Evaluation;
use App\Models\EvaluationSectors;
use App\Models\FairDecisionSectors;
use App\Models\QuestionGroups;
use App\Models\Questionnaires;
use App\Models\RiskFactors;
use App\Models\RiskMatrix;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Auth;

class EvaluationRepository
{
    /**
     * Check if the current user has a premium subscription
     *
     * @return bool
     */
    private static function isPremiumUser()
    {
        $user = User::where('_id', Auth::id())->first();
        if (!$user) return false;

        $subscriptionService = app(SubscriptionService::class);
        $activeSubscriptionData = $subscriptionService->fetchActiveSubscriptionData($user->_id);

        return $activeSubscriptionData && $activeSubscriptionData['package']['package_price'] > 0;
    }
    /**
     * Perform risk evaluation for a given evaluation ID.
     *
     * @param string $evaluation_id
     * @return array
     */
    public static function riskEvaluation($evaluation_id)
    {
        // Get the authenticated user's ID
        $user_id = Auth::id();

        // Retrieve the evaluation for the specified user and ID
        $evaluation = Evaluation::where('user_id', $user_id)->where('_id', $evaluation_id)->first();

        // Initialize the result array with the evaluation
        $rv['evaluation'] = $evaluation;

        // Perform risk evaluation based on the evaluation category
        if ($evaluation['category'] == 'et') {
            $rv['riskReport'] = self::etRiskReportEnhanced($evaluation); // Use enhanced method
        } elseif ($evaluation['category'] == 'eta') {
            $rv['riskReport'] = self::etaRiskReport($evaluation); // Existing method, could be enhanced if needed
            // Fetch additional information for evaluation sectors
            $rv['evaluation']['evaluation_sector'] = EvaluationSectors::where('parent_id', 0)
                ->where('uid', (int)$rv['evaluation']['evaluation_sector'])
                ->first();
            $rv['evaluation']['evaluation_sub_sector'] = EvaluationSectors::where('parent_id', (int)$rv['evaluation']['evaluation_sector']['uid'])
                ->where('uid', (int)$rv['evaluation']['evaluation_sub_sector'])
                ->first();
        } elseif ($evaluation['category'] == 'eta-fd') {
            $rv['riskReport'] = self::etaFdRiskReport($evaluation);
            // Fetch additional information for fair decision sectors
            $rv['evaluation']['evaluation_sector'] = FairDecisionSectors::where('parent_id', 0)
                ->where('uid', (int)$rv['evaluation']['evaluation_sector'])
                ->first();
            $rv['evaluation']['evaluation_sub_sector'] = FairDecisionSectors::where('parent_id', (int)$rv['evaluation']['evaluation_sector']['uid'])
                ->where('uid', (int)$rv['evaluation']['evaluation_sub_sector'])
                ->first();
        } elseif ($evaluation['category'] == 'nt') {
            $rv['riskReport'] = self::ntRiskReportEnhanced($evaluation); // Use enhanced method
        } elseif ($evaluation['category'] == 'fd') {
            $rv['riskReport'] = self::fdRiskReport($evaluation);
        } else {
            $rv['riskReport'] = null;
        }

        // Generate compliance checklist
        $rv['complianceChecklist'] = self::generateComplianceChecklist($evaluation);

        // Update the evaluation with the generated risk report and compliance checklist
        $evaluationReport = $rv['riskReport'];
        $evaluationReport['complianceChecklist'] = $rv['complianceChecklist'];

        Evaluation::where('_id', $evaluation_id)->update([
            'report' => $evaluationReport,
            'last_compliance_review' => now(),
            'next_review_due' => now()->addMonths(3) // Quarterly review
        ]);

        // Return the result array
        return $rv;
    }

    /**
     * Calculate the risk report for the Evaluation Tool category.
     *
     * @param string $evaluation_id - The ID of the evaluation.
     * @return array - Array containing the final risk report.
     */
    public static function etRiskReport($evaluation)
    {
        // Initialize an array to store information about domains.
        $domains = [];

        // Loop through each answer in the evaluation to identify domains.
        foreach ($evaluation['answers'] as $domainID => $answer) {
            $group_uid = str_replace('domain_', '', $domainID);
            $group = QuestionGroups::where('uid', (int)$group_uid)->first();
            $domains[] = $group->toArray();
        }

        // Loop through each identified domain to calculate risk report.
        foreach ($domains as &$domain) {
            // Check if answers for the current domain are not null.
            if (isset($evaluation['answers']['domain_' . $domain['uid']]) && $evaluation['answers']['domain_' . $domain['uid']] != null) {
                // Arrange and Group answers by Questions.
                $qSet = [];
                foreach ($evaluation['answers']['domain_' . $domain['uid']] as $sq => $sr) {
                    $qId = substr($sq, 0, strpos($sq, "_"));
                    if (!isset($qSet[$qId])) {
                        $qSet[$qId] = [];
                    }
                    $qSet[$qId][] = $sr;
                }

                // Calculate Risk for each Question.
                $sl = 0;
                $SectionQuestions = [];
                $SectionQuestionsRiskLevel = [];
                foreach ($qSet as $eachQSet) {
                    $sl++;
                    $riskFactors = 0;
                    $riskMembership = 0;
                    foreach ($eachQSet as $qSetV) {
                        $riskFactors = $riskFactors + ((float)$qSetV * $domain['weight']);
                        $riskMembership = $riskMembership + $domain['weight'];
                    }
                    $SectionQuestions['q' . $sl] = Helpers::num2format($riskFactors / $riskMembership);
                    $SectionQuestionsRiskLevel['q' . $sl] = Evaluation::riskToLevel($SectionQuestions['q' . $sl]);
                }

                // Calculate Risk for each Section.
                $riskFactors = 0;
                $riskMembership = 0;
                foreach ($SectionQuestions as $eachQRisk) {
                    $riskFactors = $riskFactors + ((float)$eachQRisk * $domain['weight']);
                    $riskMembership = $riskMembership + $domain['weight'];
                }
                $SectionRisk = Helpers::num2format($riskFactors / $riskMembership);

                // Store the risk report for the current domain.
                $domain['risk_report'] = [
                    'Risk' => $SectionRisk,
                    'RiskLevel' => Evaluation::riskToLevel($SectionRisk),
                    'questionRisk' => $SectionQuestions,
                    'questionRiskLevel' => $SectionQuestionsRiskLevel,
                ];
            }
        }

        // Calculate Final Risk across all domains.
        $riskFactors = 0;
        $riskMembership = 0;
        $TotalRiskValues = 0;
        foreach ($domains as $dmn) {
            if (isset($dmn['risk_report'])) {
                $TotalRiskValues = $TotalRiskValues + (float)$dmn['risk_report']['Risk'];
                $riskFactors = $riskFactors + ((float)$dmn['risk_report']['Risk'] * $dmn['weight']);
                $riskMembership = $riskMembership + $dmn['weight'];
            }
        }

        // Calculate Risk Percentages for each domain.
        foreach ($domains as &$dm) {
            if (isset($dm['risk_report'])) { // Check if 'risk_report' exists
                $dm['risk_report']['risk_percentage'] = $TotalRiskValues != 0 ? Helpers::num2format(($dm['risk_report']['Risk'] / $TotalRiskValues) * 100):0;
                $dm['risk_report']['risk_color'] = Evaluation::levelToColor($dm['risk_report']['Risk']);
            }
        }

        // Initialize Risk Counter.
        $RiskCounter = ['Low' => 0, 'Limited' => 0, 'High' => 0, 'No' => 0];

        // Count the number of risks at each level.
        foreach ($domains as $rc) {
            if (isset($rc['risk_report'])) {
                foreach ($rc['risk_report']['questionRiskLevel'] as $ql) {
                    if ($ql == 'Low') {
                        $RiskCounter['Low']++;
                    } else if ($ql == 'Limited') {
                        $RiskCounter['Limited']++;
                    } else if ($ql == 'High') {
                        $RiskCounter['High']++;
                    } else if ($ql == 'No') {
                        $RiskCounter['No']++;
                    }
                }
            }
        }

        // Calculate Risk Percentages for the entire evaluation.
        $RiskTotal = $RiskCounter['Low'] + $RiskCounter['Limited'] + $RiskCounter['High'] + $RiskCounter['No'];
        $RiskPercentage = [
            'Low' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Low'] / $RiskTotal) * 100)) : 0,
            'Limited' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Limited'] / $RiskTotal) * 100)) : 0,
            'High' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['High'] / $RiskTotal) * 100)) : 0,
            'No' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['No'] / $RiskTotal) * 100)) : 0
        ];

        // Final Risk Result.
        $rv = [];
        $rv['finalRisk'] = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
        $rv['finalRiskLevel'] = Evaluation::riskToLevel($rv['finalRisk']);
        $rv['sections'] = $domains;
        $rv['riskCounter'] = $RiskCounter;
        $rv['riskPercentage'] = $RiskPercentage;

        // Additional processing for premium users.
        if (self::isPremiumUser()) {
            // Check if chatGPT information is not available in the evaluation report.
            if (!isset($evaluation->report['chatGPT']) || $evaluation->report['chatGPT'] == null) {
                // Prepare a question for ChatGPT based on the evaluation results.
                $questionGPT = 'I am using a Risk evaluation system for AI systems. ';
                $questionGPT .= 'I did make an evaluation as technology uses falls under the ';
                $questionGPT .= $rv['finalRiskLevel'];
                $questionGPT .= ' Risk level. ';
                $qGroups = QuestionGroups::whereNull('domain')->get()->toArray();
                foreach ($qGroups as $qGroup) {
                    $domainEt = 'domain_' . $qGroup['uid'];
                    $questions = Questionnaires::where('group', $qGroup['title'])->where('category', 'et')->get()->toArray();
                    foreach ($questions as $k => $question) {
                        if (isset($evaluation->answers[$domainEt]) && $evaluation->answers[$domainEt] != null) {
                            $questionGPT .= 'For Question ' . ($k + 1) . ', ';
                            if (isset($question['option_1']['title']) && $question['option_1']['title'] != null) {
                                $questionGPT .= 'Firstly, for ';
                                $questionGPT .= $question['option_1']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q1']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_1']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                            if (isset($question['option_2']['title']) && $question['option_2']['title'] != null) {
                                $questionGPT .= 'Secondly, for ';
                                $questionGPT .= $question['option_2']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q2']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_2']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                            if (isset($question['option_3']['title']) && $question['option_3']['title'] != null) {
                                $questionGPT .= 'Thirdly, for ';
                                $questionGPT .= $question['option_3']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q3']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_3']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                        }
                    }
                }
                $questionGPT .= ' Tell me why the risk level for this section is ' . $rv['finalRiskLevel'] . ' and what is the mitigation strategies? ';

                // Use ChatGPT to get additional insights based on the provided question.
                $rv['chatGPT'] = Helpers::askChatGPT($questionGPT);
            } else {
                // If chatGPT information is already available in the evaluation report, use it.
                $rv['chatGPT'] = $evaluation->report['chatGPT'];
            }
        }

        // Return the final risk report.
        return $rv;
    }

    public static function etaFdRiskReport($evaluation)
    {
        // Initialize an array to store information about domains.
        $sector = null;
        $domains = [];

        // Loop through each answer in the evaluation to identify domains.
        foreach ($evaluation['answers'] as $domainID => $answer) {
            $uids = str_replace('domain_', '', $domainID);
            $uids = explode('_', $uids);
            $sectorId = $uids[0];
            $subSectorId = $uids[1];
            $sector = FairDecisionSectors::where('uid', (int)$sectorId)->where('parent_id', 0)->first();
            $subSector = FairDecisionSectors::where('uid', (int)$subSectorId)->where('parent_id', (int)$sectorId)->first();
            $domains[] = $subSector->toArray();
        }


        // Loop through each identified domain to calculate risk report.
        foreach ($domains as &$domain) {
            $answerKey = 'domain_' . $domain['parent_id'] . '_' . $domain['uid'];
            // Check if answers for the current domain are not null.
            if (isset($evaluation['answers'][$answerKey]) && $evaluation['answers'][$answerKey] != null) {
                // Arrange and Group answers by Questions.
                $qSet = [];
                foreach ($evaluation['answers'][$answerKey] as $sq => $sr) {
                    $qId = substr($sq, 0, strpos($sq, "_"));
                    if (!isset($qSet[$qId])) {
                        $qSet[$qId] = [];
                    }
                    $qSet[$qId][] = $sr;
                }

                // Calculate Risk for each Question.
                $sl = 0;
                $SectionQuestions = [];
                $SectionQuestionsRiskLevel = [];
                foreach ($qSet as $eachQSet) {
                    $sl++;
                    $riskFactors = 0;
                    $riskMembership = 0;
                    foreach ($eachQSet as $qSetV) {
                        $riskFactors = $riskFactors + ((float)$qSetV * $domain['weight']);
                        $riskMembership = $riskMembership + $domain['weight'];
                    }
                    $SectionQuestions['q' . $sl] = Helpers::num2format($riskFactors / $riskMembership);
                    $SectionQuestionsRiskLevel['q' . $sl] = Evaluation::riskToLevel($SectionQuestions['q' . $sl]);
                }

                // Calculate Risk for each Section.
                $riskFactors = 0;
                $riskMembership = 0;
                foreach ($SectionQuestions as $eachQRisk) {
                    $riskFactors = $riskFactors + ((float)$eachQRisk * $domain['weight']);
                    $riskMembership = $riskMembership + $domain['weight'];
                }
                $SectionRisk = Helpers::num2format($riskFactors / $riskMembership);

                // Store the risk report for the current domain.
                $domain['risk_report'] = [
                    'Risk' => $SectionRisk,
                    'RiskLevel' => Evaluation::riskToLevel($SectionRisk),
                    'questionRisk' => $SectionQuestions,
                    'questionRiskLevel' => $SectionQuestionsRiskLevel,
                ];
            }
        }

        // Calculate Final Risk across all domains.
        $riskFactors = 0;
        $riskMembership = 0;
        $TotalRiskValues = 0;
        foreach ($domains as $dmn) {
            if (isset($dmn['risk_report'])) {
                $TotalRiskValues = $TotalRiskValues + (float)$dmn['risk_report']['Risk'];
                $riskFactors = $riskFactors + ((float)$dmn['risk_report']['Risk'] * $dmn['weight']);
                $riskMembership = $riskMembership + $dmn['weight'];
            }
        }

        // Calculate Risk Percentages for each domain.
        foreach ($domains as &$dm) {
            if (isset($dm['risk_report'])) { // Check if 'risk_report' exists
                $dm['risk_report']['risk_percentage'] = $TotalRiskValues != 0 ? Helpers::num2format(($dm['risk_report']['Risk'] / $TotalRiskValues) * 100):0;
                $dm['risk_report']['risk_color'] = Evaluation::levelToColor($dm['risk_report']['Risk']);
            }
        }

        // Initialize Risk Counter.
        $RiskCounter = ['Low' => 0, 'Limited' => 0, 'High' => 0, 'No' => 0];

        // Count the number of risks at each level.
        foreach ($domains as $rc) {
            if (isset($rc['risk_report'])) {
                foreach ($rc['risk_report']['questionRiskLevel'] as $ql) {
                    if ($ql == 'Low') {
                        $RiskCounter['Low']++;
                    } else if ($ql == 'Limited') {
                        $RiskCounter['Limited']++;
                    } else if ($ql == 'High') {
                        $RiskCounter['High']++;
                    } else if ($ql == 'No') {
                        $RiskCounter['No']++;
                    }
                }
            }
        }

        // Calculate Risk Percentages for the entire evaluation.
        $RiskTotal = $RiskCounter['Low'] + $RiskCounter['Limited'] + $RiskCounter['High'] + $RiskCounter['No'];
        $RiskPercentage = [
            'Low' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Low'] / $RiskTotal) * 100)) : 0,
            'Limited' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Limited'] / $RiskTotal) * 100)) : 0,
            'High' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['High'] / $RiskTotal) * 100)) : 0,
            'No' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['No'] / $RiskTotal) * 100)) : 0
        ];

        // Final Risk Result.
        $rv = [];
        $rv['finalRisk'] = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
        $rv['finalRiskLevel'] = Evaluation::riskToLevel($rv['finalRisk']);
        $rv['sections'] = $domains;
        $rv['riskCounter'] = $RiskCounter;
        $rv['riskPercentage'] = $RiskPercentage;

        // Additional processing for premium users.
        if (self::isPremiumUser()) {
            // Check if chatGPT information is not available in the evaluation report.
            if (!isset($evaluation->report['chatGPT']) || $evaluation->report['chatGPT'] == null) {
                // Prepare a question for ChatGPT based on the evaluation results.
                $questionGPT = 'I am using a Fair Decision analysis system for AI systems. ';
                $questionGPT .= 'I did make a Fair Decision analysis as technology uses falls under the ';
                $questionGPT .= $rv['finalRiskLevel'];
                $questionGPT .= ' Risk level. ';
                foreach ($domains as $qGroup) {
                    $domainEt = 'domain_' . $qGroup['parent_id'] . '_' . $qGroup['uid'];
                    $questions = Questionnaires::where('sector', (int)$qGroup['parent_id'])->where('sub_sector', (int)$qGroup['uid'])->where('category', 'eta-fd')->get()->toArray();
                    foreach ($questions as $k => $question) {
                        if (isset($evaluation->answers[$domainEt]) && $evaluation->answers[$domainEt] != null) {
                            $questionGPT .= 'For Question ' . ($k + 1) . ', ';
                            if (isset($question['option_1']['title']) && $question['option_1']['title'] != null) {
                                $questionGPT .= 'Firstly, for ';
                                $questionGPT .= $question['option_1']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q1']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_1']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                            if (isset($question['option_2']['title']) && $question['option_2']['title'] != null) {
                                $questionGPT .= 'Secondly, for ';
                                $questionGPT .= $question['option_2']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q2']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_2']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                            if (isset($question['option_3']['title']) && $question['option_3']['title'] != null) {
                                $questionGPT .= 'Thirdly, for ';
                                $questionGPT .= $question['option_3']['title'];
                                $questionGPT .= ' I answer as ';
                                $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEt][$question['_id'] . '_q3']);
                                $questionGPT .= ' which is showing ';
                                $questionGPT .= $question['option_3']['risk_level'];
                                $questionGPT .= ' risk in that system. ';
                            }
                        }
                    }
                }
                $questionGPT .= ' Tell me why the risk level for this section is ' . $rv['finalRiskLevel'] . ' and what is the mitigation strategies? ';

                // Use ChatGPT to get additional insights based on the provided question.
                $rv['chatGPT'] = Helpers::askChatGPT($questionGPT);
            } else {
                // If chatGPT information is already available in the evaluation report, use it.
                $rv['chatGPT'] = $evaluation->report['chatGPT'];
            }
        }

        // Return the final risk report.
        return $rv;
    }

    /**
     * Calculate the risk report for the Evaluation Tool Specific Domain category.
     *
     * @param array $evaluation - The evaluation data containing answers.
     * @return array - Array containing the final risk report.
     */
    public static function etaRiskReport($evaluation)
    {
        // Initialize variables to store sector, sub-sector, and domain information.
        $sector = null;
        $sub_sector = null;
        $domain = null;

        // Loop through each answer in the evaluation to extract sector, sub-sector, and domain.
        foreach ($evaluation['answers'] as $domainID => $answer) {
            $uids = str_replace('domain_', '', $domainID);
            if (strpos($uids, '_') !== false) { // Corrected check for underscore
                $uids_arr = explode('_', $uids);
                $sector = $uids_arr[0];
                $sub_sector = $uids_arr[1];
            } else {
                $sector = $uids;
            }
            $domain = $domainID;
        }

        // Calculate the weight for each question based on the total number of questions.
        $totalQuestions = Questionnaires::where('category', $evaluation['category'])
            ->where('sector', (int)$sector)
            ->where(function ($q) use ($sub_sector) {
                if ($sub_sector != null) {
                    $q->where('sub_sector', (int)$sub_sector);
                }
            })->count();
        $weight = $totalQuestions > 0 ? 1 / $totalQuestions : 0; // Prevent division by zero

        // Arrange and Group answers by Questions.
        $qSet = [];
        if (isset($evaluation['answers'][$domain])) {
            foreach ($evaluation['answers'][$domain] as $sq => $sr) {
                $qId = substr($sq, 0, strpos($sq, "_"));
                if (!isset($qSet[$qId])) {
                    $qSet[$qId] = [];
                }
                $qSet[$qId][] = $sr;
            }
        }


        // Calculate Risk for each Question.
        $sl = 0;
        $SectionQuestions = [];
        $SectionQuestionsRiskLevel = [];
        foreach ($qSet as $eachQSet) {
            $sl++;
            $riskFactors = 0;
            $riskMembership = 0;
            foreach ($eachQSet as $qSetV) {
                $riskFactors = $riskFactors + ((float)$qSetV * $weight);
                $riskMembership = $riskMembership + $weight;
            }
            // Calculate and store risk for each question in the section.
            $SectionQuestions['q' . $sl] = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
            $SectionQuestionsRiskLevel['q' . $sl] = Evaluation::riskToLevel($SectionQuestions['q' . $sl]);
        }

        // Calculate Risk for each Section.
        $riskFactors = 0;
        $riskMembership = 0;
        foreach ($SectionQuestions as $eachQRisk) {
            $riskFactors = $riskFactors + ((float)$eachQRisk * $weight);
            $riskMembership = $riskMembership + $weight;
        }
        // Calculate and store risk for the entire section.
        $SectionRisk = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
        $risk_report = [
            'Risk' => $SectionRisk,
            'RiskLevel' => Evaluation::riskToLevel($SectionRisk),
            'questionRisk' => $SectionQuestions,
            'questionRiskLevel' => $SectionQuestionsRiskLevel,
        ];

        // Initialize Risk Counter.
        $RiskCounter = ['Low' => 0, 'Limited' => 0, 'High' => 0, 'No' => 0];
        foreach ($SectionQuestionsRiskLevel as $ql) {
            if ($ql == 'Low') {
                $RiskCounter['Low']++;
            } else if ($ql == 'Limited') {
                $RiskCounter['Limited']++;
            } else if ($ql == 'High') {
                $RiskCounter['High']++;
            } else if ($ql == 'No') {
                $RiskCounter['No']++;
            }
        }

        // Calculate Risk Percentages for the entire evaluation.
        $RiskTotal = $RiskCounter['Low'] + $RiskCounter['Limited'] + $RiskCounter['High'] + $RiskCounter['No'];
        $RiskPercentage = [
            'Low' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Low'] / $RiskTotal) * 100)) : 0,
            'Limited' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Limited'] / $RiskTotal) * 100)) : 0,
            'High' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['High'] / $RiskTotal) * 100)) : 0,
            'No' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['No'] / $RiskTotal) * 100)) : 0
        ];

        // Final Risk Result.
        $rv = [];
        $rv['finalRisk'] = $risk_report['Risk'];
        $rv['finalRiskLevel'] = $risk_report['RiskLevel'];
        $rv['risk_report'] = $risk_report;
        $rv['riskCounter'] = $RiskCounter;
        $rv['riskPercentage'] = $RiskPercentage;

        // Additional processing for premium users.
        if (self::isPremiumUser()) {
            if (!isset($evaluation->report['chatGPT']) || $evaluation->report['chatGPT'] == null) {
                $domainEta = 'domain_' . $evaluation->evaluation_sector;
                if ($evaluation->evaluation_sub_sector != null) {
                    $domainEta .= '_' . $evaluation->evaluation_sub_sector;
                }

                $questions = Questionnaires::whereIn('_id', array_keys($qSet))->get()->toArray();
                $questionGPT = 'I am using a Risk evaluation system for AI systems. ';
                $questionGPT .= 'I did make an evaluation where my technology uses in ' . $evaluation->title . '. domain falls under the ';
                $questionGPT .= $rv['finalRiskLevel'];
                $questionGPT .= ' Risk level. ';
                foreach ($questions as $k => $question) {
                    $questionGPT .= 'For Question ' . ($k + 1) . ', ';
                    if (isset($question['option_1']['title']) && $question['option_1']['title'] != null) {
                        $questionGPT .= 'Firstly, for ';
                        $questionGPT .= $question['option_1']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEta][$question['_id'] . '_q1']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_1']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_2']['title']) && $question['option_2']['title'] != null) {
                        $questionGPT .= 'Secondly, for ';
                        $questionGPT .= $question['option_2']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEta][$question['_id'] . '_q2']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_2']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_3']['title']) && $question['option_3']['title'] != null) {
                        $questionGPT .= 'Thirdly, for ';
                        $questionGPT .= $question['option_3']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainEta][$question['_id'] . '_q3']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $question['option_3']['risk_level'];
                        $questionGPT .= ' risk in that system. ';
                    }
                }
                $questionGPT .= ' Tell me why the risk level for this section is ' . $rv['finalRiskLevel'] . ' and what is the mitigation strategies? ';
                // Use ChatGPT to get additional insights based on the provided question.
                $rv['chatGPT'] = Helpers::askChatGPT($questionGPT);
            } else {
                // If chatGPT information is already available in the evaluation report, use it.
                $rv['chatGPT'] = $evaluation->report['chatGPT'];
            }
        }

        // Return the final risk report.
        return $rv;
    }

    /**
     * Calculate the risk report for the Non-Technology (NT) category.
     *
     * @param array $evaluation - The evaluation data containing answers.
     * @return array - Array containing the final risk report.
     */
    public static function ntRiskReport($evaluation)
    {
        // Calculate the weight for each question based on the total number of questions in the NT category.
        $totalQuestions = Questionnaires::where('category', 'nt')->count();
        $weight = $totalQuestions > 0 ? 1 / $totalQuestions : 0; // Prevent division by zero

        // Arrange and Group answers by Questions.
        $qSet = [];
        if (isset($evaluation['answers']['nt'])) {
            foreach ($evaluation['answers']['nt'] as $sq => $sr) {
                $qId = substr($sq, 0, strpos($sq, "_"));
                if (!isset($qSet[$qId])) {
                    $qSet[$qId] = [];
                }
                $qSet[$qId][] = $sr;
            }
        }


        // Calculate Risk for each Question.
        $sl = 0;
        $SectionQuestions = [];
        $SectionQuestionsRiskLevel = [];
        foreach ($qSet as $eachQSet) {
            $sl++;
            $riskFactors = 0;
            $riskMembership = 0;
            foreach ($eachQSet as $qSetV) {
                $riskFactors = $riskFactors + ((float)$qSetV * $weight);
                $riskMembership = $riskMembership + $weight;
            }
            // Calculate and store risk for each question in the section.
            $SectionQuestions['q' . $sl] = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
            $SectionQuestionsRiskLevel['q' . $sl] = Evaluation::riskToLevel($SectionQuestions['q' . $sl]);
        }

        // Calculate Risk for each Section.
        $riskFactors = 0;
        $riskMembership = 0;
        foreach ($SectionQuestions as $eachQRisk) {
            $riskFactors = $riskFactors + ((float)$eachQRisk * $weight);
            $riskMembership = $riskMembership + $weight;
        }
        // Calculate and store risk for the entire section.
        $SectionRisk = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
        $risk_report = [
            'Risk' => $SectionRisk,
            'RiskLevel' => Evaluation::riskToLevel($SectionRisk),
            'questionRisk' => $SectionQuestions,
            'questionRiskLevel' => $SectionQuestionsRiskLevel,
        ];

        // RiskCounter
        $RiskCounter = ['Low' => 0, 'Limited' => 0, 'High' => 0, 'No' => 0];
        foreach ($SectionQuestionsRiskLevel as $ql) {
            if ($ql == 'Low') {
                $RiskCounter['Low']++;
            } else if ($ql == 'Limited') {
                $RiskCounter['Limited']++;
            } else if ($ql == 'High') {
                $RiskCounter['High']++;
            } else if ($ql == 'No') {
                $RiskCounter['No']++;
            }
        }

        // RiskPercentage
        $RiskTotal = $RiskCounter['Low'] + $RiskCounter['Limited'] + $RiskCounter['High'] + $RiskCounter['No'];
        $RiskPercentage = [
            'Low' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Low'] / $RiskTotal) * 100)) : 0,
            'Limited' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Limited'] / $RiskTotal) * 100)) : 0,
            'High' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['High'] / $RiskTotal) * 100)) : 0,
            'No' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['No'] / $RiskTotal) * 100)) : 0
        ];

        // Final Risk Result.
        $rv = [];
        $rv['finalRisk'] = $risk_report['Risk'];
        $rv['finalRiskLevel'] = $risk_report['RiskLevel'];
        $rv['risk_report'] = $risk_report;
        $rv['riskCounter'] = $RiskCounter;
        $rv['riskPercentage'] = $RiskPercentage;

        // Additional processing for premium users.
        if (self::isPremiumUser()) {
            if (!isset($evaluation->report['chatGPT']) || $evaluation->report['chatGPT'] == null) {
                $domainNt = 'nt';
                $questions = Questionnaires::whereIn('_id', array_keys($qSet))->where('category', 'nt')->get()->toArray();
                $questionGPT = 'I am using a Risk evaluation system for AI systems. ';
                $questionGPT .= 'I did make an evaluation as non-technology uses fall under the ';
                $questionGPT .= $rv['finalRiskLevel'];
                $questionGPT .= ' Risk level. ';
                foreach ($questions as $k => $question) {
                    $questionGPT .= 'For Question ' . ($k + 1) . ', ';
                    if (isset($question['option_1']['title']) && $question['option_1']['title'] != null) {
                        $questionGPT .= 'Firstly, for ';
                        $questionGPT .= $question['option_1']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainNt][$question['_id'] . '_q1']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_2']['title']) && $question['option_2']['title'] != null) {
                        $questionGPT .= 'Secondly, for ';
                        $questionGPT .= $question['option_2']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainNt][$question['_id'] . '_q2']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_3']['title']) && $question['option_3']['title'] != null) {
                        $questionGPT .= 'Thirdly, for ';
                        $questionGPT .= $question['option_3']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainNt][$question['_id'] . '_q3']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                }
                $questionGPT .= ' Tell me why the risk level for this section is ' . $rv['finalRiskLevel'] . ' and what are the mitigation strategies? ';
                $rv['chatGPT'] = Helpers::askChatGPT($questionGPT);
            } else {
                $rv['chatGPT'] = $evaluation->report['chatGPT'];
            }
        }

        // Return the final risk report.
        return $rv;
    }

    /**
     * Calculate the risk report for the Fair Decision (FD) category.
     *
     * @param array $evaluation - The evaluation data containing answers.
     * @return array - Array containing the final risk report.
     */
    public static function fdRiskReport($evaluation)
    {
        // Calculate the weight for each question based on the total number of questions in the FD category.
        $totalQuestions = Questionnaires::where('category', 'fd')->count();
        $weight = $totalQuestions > 0 ? 1 / $totalQuestions : 0; // Prevent division by zero

        // Arrange and Group answers by Questions.
        $qSet = [];
        if (isset($evaluation['answers']['fd'])) {
            foreach ($evaluation['answers']['fd'] as $sq => $sr) {
                $qId = substr($sq, 0, strpos($sq, "_"));
                if (!isset($qSet[$qId])) {
                    $qSet[$qId] = [];
                }
                $qSet[$qId][] = $sr;
            }
        }


        // Calculate Risk for each Question.
        $sl = 0;
        $SectionQuestions = [];
        $SectionQuestionsRiskLevel = [];
        foreach ($qSet as $eachQSet) {
            $sl++;
            $riskFactors = 0;
            $riskMembership = 0;
            foreach ($eachQSet as $qSetV) {
                $riskFactors = $riskFactors + ((float)$qSetV * $weight);
                $riskMembership = $riskMembership + $weight;
            }
            // Calculate and store risk for each question in the section.
            $SectionQuestions['q' . $sl] = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
            $SectionQuestionsRiskLevel['q' . $sl] = Evaluation::riskToLevel($SectionQuestions['q' . $sl]);
        }

        // Calculate Risk for each Section.
        $riskFactors = 0;
        $riskMembership = 0;
        foreach ($SectionQuestions as $eachQRisk) {
            $riskFactors = $riskFactors + ((float)$eachQRisk * $weight);
            $riskMembership = $riskMembership + $weight;
        }
        // Calculate and store risk for the entire section.
        $SectionRisk = $riskMembership != 0 ? Helpers::num2format($riskFactors / $riskMembership) : 0;
        $risk_report = [
            'Risk' => $SectionRisk,
            'RiskLevel' => Evaluation::riskToLevel($SectionRisk),
            'questionRisk' => $SectionQuestions,
            'questionRiskLevel' => $SectionQuestionsRiskLevel,
        ];

        // RiskCounter
        $RiskCounter = ['Low' => 0, 'Limited' => 0, 'High' => 0, 'No' => 0];
        foreach ($SectionQuestionsRiskLevel as $ql) {
            if ($ql == 'Low') {
                $RiskCounter['Low']++;
            } else if ($ql == 'Limited') {
                $RiskCounter['Limited']++;
            } else if ($ql == 'High') {
                $RiskCounter['High']++;
            } else if ($ql == 'No') {
                $RiskCounter['No']++;
            }
        }

        // RiskPercentage
        $RiskTotal = $RiskCounter['Low'] + $RiskCounter['Limited'] + $RiskCounter['High'] + $RiskCounter['No'];
        $RiskPercentage = [
            'Low' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Low'] / $RiskTotal) * 100)) : 0,
            'Limited' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['Limited'] / $RiskTotal) * 100)) : 0,
            'High' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['High'] / $RiskTotal) * 100)) : 0,
            'No' => $RiskTotal != 0 ? round(Helpers::num2format(($RiskCounter['No'] / $RiskTotal) * 100)) : 0
        ];

        // Final Risk Result.
        $rv = [];
        $rv['finalRisk'] = $risk_report['Risk'];
        $rv['finalRiskLevel'] = $risk_report['RiskLevel'];
        $rv['risk_report'] = $risk_report;
        $rv['riskCounter'] = $RiskCounter;
        $rv['riskPercentage'] = $RiskPercentage;

        // Additional processing for premium users.
        if (self::isPremiumUser()) {
            if (!isset($evaluation->report['chatGPT']) || $evaluation->report['chatGPT'] == null) {
                $domainFd = 'fd';
                $questions = Questionnaires::whereIn('_id', array_keys($qSet))->where('category', 'fd')->get()->toArray();
                $questionGPT = 'I am using a Risk evaluation system for AI systems. ';
                $questionGPT .= 'I did make an evaluation for the Financial Domain as it falls under the ';
                $questionGPT .= $rv['finalRiskLevel'];
                $questionGPT .= ' Risk level. ';
                foreach ($questions as $k => $question) {
                    $questionGPT .= 'For Question ' . ($k + 1) . ', ';
                    if (isset($question['option_1']['title']) && $question['option_1']['title'] != null) {
                        $questionGPT .= 'Firstly, for ';
                        $questionGPT .= $question['option_1']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainFd][$question['_id'] . '_q1']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_2']['title']) && $question['option_2']['title'] != null) {
                        $questionGPT .= 'Secondly, for ';
                        $questionGPT .= $question['option_2']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainFd][$question['_id'] . '_q2']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                    if (isset($question['option_3']['title']) && $question['option_3']['title'] != null) {
                        $questionGPT .= 'Thirdly, for ';
                        $questionGPT .= $question['option_3']['title'];
                        $questionGPT .= ' I answer as ';
                        $questionGPT .= Questionnaires::getMarksToAns($evaluation->answers[$domainFd][$question['_id'] . '_q3']);
                        $questionGPT .= ' which is showing ';
                        $questionGPT .= $risk_report['questionRiskLevel']['q' . ($k + 1)];
                        $questionGPT .= ' risk in that system. ';
                    }
                }
                $questionGPT .= ' Tell me why the risk level for this section is ' . $rv['finalRiskLevel'] . ' and what are the mitigation strategies? ';
                $rv['chatGPT'] = Helpers::askChatGPT($questionGPT);
            } else {
                $rv['chatGPT'] = $evaluation->report['chatGPT'];
            }
        }

        // Return the final risk report.
        return $rv;
    }

    ## Enhanced Risk Calculation and Reporting

    /**
     * Enhanced risk calculation with regulatory multipliers
     */
    public static function calculateEnhancedRisk($evaluation, $baseRisk)
    {
        $risk_multiplier = $evaluation->risk_multiplier ?? 1.0;
        $enhanced_risk = $baseRisk * $risk_multiplier;

        // Cap the risk at 10
        $enhanced_risk = min($enhanced_risk, 10.0);

        return round($enhanced_risk, 2);
    }

    /**
     * Enhanced NT Risk Report with regulatory context
     */
    public static function ntRiskReportEnhanced($evaluation)
    {
        $baseReport = self::ntRiskReport($evaluation);

        // Apply risk multiplier to base calculations
        $baseReport['finalRisk'] = self::calculateEnhancedRisk($evaluation, $baseReport['finalRisk']);
        $baseReport['finalRiskLevel'] = Evaluation::riskToLevel($baseReport['finalRisk']);

        // Add regulatory context
        $baseReport['regulatory_context'] = [
            'ai_system_type' => $evaluation->ai_system_type,
            'operating_region' => $evaluation->operating_region,
            'decision_type' => $evaluation->decision_type,
            'customer_facing' => $evaluation->customer_facing,
            'risk_multiplier' => $evaluation->risk_multiplier
        ];

        // Generate AI system specific questions analysis
        $baseReport['ai_system_analysis'] = self::generateAiSystemAnalysis($evaluation);

        return $baseReport;
    }

    /**
     * Enhanced ET Risk Report with regulatory context
     */
    public static function etRiskReportEnhanced($evaluation)
    {
        $baseReport = self::etRiskReport($evaluation);

        // Apply risk multiplier to base calculations
        $baseReport['finalRisk'] = self::calculateEnhancedRisk($evaluation, $baseReport['finalRisk']);
        $baseReport['finalRiskLevel'] = Evaluation::riskToLevel($baseReport['finalRisk']);

        // Add regulatory context
        $baseReport['regulatory_context'] = [
            'ai_system_type' => $evaluation->ai_system_type,
            'operating_region' => $evaluation->operating_region,
            'decision_type' => $evaluation->decision_type,
            'customer_facing' => $evaluation->customer_facing,
            'risk_multiplier' => $evaluation->risk_multiplier
        ];

        return $baseReport;
    }

    /**
     * Generate AI system type specific analysis
     */
    public static function generateAiSystemAnalysis($evaluation)
    {
        $analysis = [];
        $ai_type = $evaluation->ai_system_type;

        switch ($ai_type) {
            case 'chatbots':
                $analysis = [
                    'specific_risks' => [
                        'Bias in conversational responses',
                        'Inappropriate content generation',
                        'Privacy in chat logs',
                        'Misinformation propagation'
                    ],
                    'regulatory_focus' => [
                        'Transparency requirements',
                        'Human escalation pathways',
                        'Content moderation',
                        'Data retention policies'
                    ],
                    'industry_standards' => [
                        'Conversational AI guidelines',
                        'Customer service regulations',
                        'Content safety standards'
                    ]
                ];
                break;

            case 'predictive':
                $analysis = [
                    'specific_risks' => [
                        'Algorithmic bias in predictions',
                        'Data quality and representativeness',
                        'Model drift and accuracy degradation',
                        'Unfair decision outcomes'
                    ],
                    'regulatory_focus' => [
                        'Algorithmic accountability',
                        'Explainability requirements',
                        'Fair lending compliance',
                        'Impact assessments'
                    ],
                    'industry_standards' => [
                        'Predictive analytics ethics',
                        'Model validation frameworks',
                        'Bias detection methodologies'
                    ]
                ];
                break;

            case 'computer_vision':
                $analysis = [
                    'specific_risks' => [
                        'Facial recognition bias',
                        'Privacy violations',
                        'Surveillance concerns',
                        'Misidentification consequences'
                    ],
                    'regulatory_focus' => [
                        'Biometric data protection',
                        'Consent requirements',
                        'Accuracy standards',
                        'Error handling procedures'
                    ],
                    'industry_standards' => [
                        'Computer vision ethics',
                        'Image processing standards',
                        'Privacy-preserving techniques'
                    ]
                ];
                break;

            case 'autonomous':
                $analysis = [
                    'specific_risks' => [
                        'Safety-critical failures',
                        'Unpredictable behavior',
                        'Human-AI interaction risks',
                        'Accountability gaps'
                    ],
                    'regulatory_focus' => [
                        'Safety certifications',
                        'Liability frameworks',
                        'Emergency protocols',
                        'Human oversight requirements'
                    ],
                    'industry_standards' => [
                        'Autonomous systems safety',
                        'Robotics standards',
                        'Fail-safe mechanisms'
                    ]
                ];
                break;

            case 'data_analysis':
                $analysis = [
                    'specific_risks' => [
                        'Data privacy violations',
                        'Analytical bias',
                        'Misinterpretation of results',
                        'Unauthorized data access'
                    ],
                    'regulatory_focus' => [
                        'Data protection compliance',
                        'Statistical accuracy',
                        'Result transparency',
                        'Access controls'
                    ],
                    'industry_standards' => [
                        'Data analytics ethics',
                        'Statistical standards',
                        'Privacy-preserving analytics'
                    ]
                ];
                break;

            default:
                $analysis = [
                    'specific_risks' => [
                        'General AI safety concerns',
                        'Bias and fairness issues',
                        'Privacy and security risks',
                        'Accountability challenges'
                    ],
                    'regulatory_focus' => [
                        'General AI governance',
                        'Risk management',
                        'Transparency measures',
                        'Human oversight'
                    ],
                    'industry_standards' => [
                        'AI ethics principles',
                        'Risk management frameworks',
                        'Governance standards'
                    ]
                ];
        }

        return $analysis;
    }

    /**
     * Generate regulatory compliance checklist
     */
    public static function generateComplianceChecklist($evaluation)
    {
        $checklist = [];
        $region = $evaluation->operating_region ?? null;
        $ai_type = $evaluation->ai_system_type ?? null;
        $decision_type = $evaluation->decision_type ?? null;
        $customer_facing = $evaluation->customer_facing ?? null;

        // EU AI Act requirements
        if ($region === 'europe') {
            $euRequirements = [
                'transparency' => [
                    'required' => $customer_facing === 'direct',
                    'description' => 'Inform users they are interacting with AI',
                    'priority' => 'High'
                ],
                'human_oversight' => [
                    'required' => $decision_type === 'automatic',
                    'description' => 'Implement human oversight mechanisms',
                    'priority' => 'High'
                ],
                'risk_management' => [
                    'required' => true,
                    'description' => 'Establish risk management system',
                    'priority' => 'Medium'
                ],
                'data_governance' => [
                    'required' => true,
                    'description' => 'Implement data governance measures',
                    'priority' => 'Medium'
                ]
            ];

            $checklist['eu_ai_act'] = $euRequirements;
        }

        // GDPR requirements
        if ($customer_facing !== 'internal') {
            $gdprRequirements = [
                'lawful_basis' => [
                    'required' => true,
                    'description' => 'Establish lawful basis for data processing',
                    'priority' => 'High'
                ],
                'consent' => [
                    'required' => true,
                    'description' => 'Implement user consent mechanisms',
                    'priority' => 'High'
                ],
                'data_subject_rights' => [
                    'required' => true,
                    'description' => 'Enable data subject rights (access, deletion, etc.)',
                    'priority' => 'Medium'
                ],
                'dpia' => [
                    'required' => $decision_type === 'automatic',
                    'description' => 'Conduct Data Protection Impact Assessment',
                    'priority' => 'High'
                ]
            ];

            $checklist['gdpr'] = $gdprRequirements;
        }

        // AI system specific requirements
        $systemRequirements = [];

        if ($ai_type === 'chatbots') {
            $systemRequirements['content_moderation'] = [
                'required' => true,
                'description' => 'Implement content moderation and safety filters',
                'priority' => 'High'
            ];
            $systemRequirements['escalation'] = [
                'required' => true,
                'description' => 'Provide human escalation pathways',
                'priority' => 'Medium'
            ];
        }

        if ($ai_type === 'autonomous') {
            $systemRequirements['safety_monitoring'] = [
                'required' => true,
                'description' => 'Implement real-time safety monitoring',
                'priority' => 'Critical'
            ];
            $systemRequirements['emergency_stop'] = [
                'required' => true,
                'description' => 'Provide emergency stop mechanisms',
                'priority' => 'Critical'
            ];
        }

        if (!empty($systemRequirements)) {
            $checklist['system_specific'] = $systemRequirements;
        }

        return $checklist;
    }
}