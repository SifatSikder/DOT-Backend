<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Pricing;
use Illuminate\Support\Facades\Log;
use App\Services\StripeService;
use App\Services\ConsultancyService;

class PricingController extends Controller
{
    protected $stripeService;
    public function __construct(StripeService $stripeService)
    {
        $this->stripeService = $stripeService;
    }
    private function success(string $msg, $data = null)
    {
        return response()->json([ 'status' => 200, 'msg' => $msg, 'data' => $data], 200);
    }
    private function error(string $msg, int $code = 400)
    {
        return response()->json([ 'status' => $code, 'msg' => $msg], $code);
    }
    private function pricingRules(): array
    {
        return [
            'package_name' => 'required|string',
            'package_level' => 'required|numeric',
            'package_price' => 'required|numeric',
            'currency' => 'required|string',
            'risk_evaluation' => 'nullable|array',
            'risk_evaluation.status' => 'nullable|boolean',
            'risk_evaluation.sessions' => 'nullable|integer|min:0',
            'risk_evaluation.includes_diagnosis' => 'nullable|boolean',
            'risk_evaluation.pay_as_you_go' => 'nullable|array',
            'risk_evaluation.pay_as_you_go.unit_cost' => 'nullable|array',
            'risk_evaluation.pay_as_you_go.unit_cost.amount' => 'nullable|numeric|min:0',
            'risk_evaluation.pay_as_you_go.unit_cost.currency' => 'nullable|string',
            'risk_evaluation.pay_as_you_go.min_quantity' => 'nullable|integer|min:0',
            'risk_evaluation.pay_as_you_go.max_quantity' => 'nullable|integer|min:0',
            'fair_decision_analysis' => 'nullable|array',
            'fair_decision_analysis.status' => 'nullable|boolean',
            'fair_decision_analysis.sessions' => 'nullable|integer|min:0',
            'fair_decision_analysis.includes_diagnosis' => 'nullable|boolean',
            'fair_decision_analysis.pay_as_you_go' => 'nullable|array',
            'fair_decision_analysis.pay_as_you_go.unit_cost' => 'nullable|array',
            'fair_decision_analysis.pay_as_you_go.unit_cost.amount' => 'nullable|numeric|min:0',
            'fair_decision_analysis.pay_as_you_go.unit_cost.currency' => 'nullable|string',
            'fair_decision_analysis.pay_as_you_go.min_quantity' => 'nullable|integer|min:0',
            'fair_decision_analysis.pay_as_you_go.max_quantity' => 'nullable|integer|min:0',
            'online_consultancy_hours' => 'nullable|array',
            'online_consultancy_hours.status' => 'nullable|boolean',
            'online_consultancy_hours.hours' => 'nullable|integer|min:0',
            'online_consultancy_hours.pay_as_you_go' => 'nullable|array',
            'online_consultancy_hours.pay_as_you_go.unit_cost' => 'nullable|array',
            'online_consultancy_hours.pay_as_you_go.unit_cost.amount' => 'nullable|numeric|min:0',
            'online_consultancy_hours.pay_as_you_go.unit_cost.currency' => 'nullable|string',
            'online_consultancy_hours.pay_as_you_go.min_quantity' => 'nullable|integer|min:0',
            'online_consultancy_hours.pay_as_you_go.max_quantity' => 'nullable|integer|min:0',
        ];
    }
    public function createPricing(Request $request)
    {
        $validated_price_package = $request->validate($this->pricingRules());
        $pricings = Pricing::all();
        foreach ($pricings as $pricing) {
            if (strtolower($pricing->package_name) == strtolower($validated_price_package['package_name'])) {
                return $this->error('Pricing with this package name already exists!', 400);
            }
        }
        $validated_price_package['stripe_product_id'] = null;
        $validated_price_package['stripe_price_id'] = null;
        try{
            if ($validated_price_package['package_price'] > 0) {
                $stripeData = $this->stripeService->createStripeProductAndPrice($validated_price_package);
                $validated_price_package['stripe_product_id'] = $stripeData['stripe_product_id'];
                $validated_price_package['stripe_price_id'] = $stripeData['stripe_price_id'];
            }
            $pricing = Pricing::create($validated_price_package);
            return $this->success('Pricing created successfully!', $pricing);
        } catch (\Exception $e) {
            return $this->error('Stripe error: ' . $e->getMessage(), 500);
        }
    }
    public function getAllPricing()
    {
        Log::info('Pricings fetched successfully!');
        $pricings = Pricing::all();
        return $this->success('Pricings fetched successfully!', $pricings);
    }
    public function getSinglePricing($id)
    {
        $pricing = Pricing::find($id);

        if (!$pricing) return $this->error('Pricing not found.', 404);

        return $this->success('Pricing fetched successfully!', $pricing);
    }
    public function deletePricing($id)
    {
        $pricing = Pricing::find($id);

        if (!$pricing) return $this->error('Pricing not found.', 404);

        $this->stripeService->archiveProductIfExists($pricing->stripe_product_id);

        $pricing->delete();

        return $this->success('Pricing deleted successfully.');
    }
    public function updatePricing(Request $request, $id)
    {
        $validated_price_package = $request->validate($this->pricingRules());

        $pricing = Pricing::find($id);

        if (!$pricing) return $this->error('Pricing not found.', 404);
        $updated_stripe_details = $this->stripeService->updateProductAndPrice($validated_price_package, $pricing->stripe_product_id);
        $validated_price_package = array_merge($validated_price_package, $updated_stripe_details);
        $pricing->update($validated_price_package);
        ConsultancyService::recalculateUsageForPackage( $id);

        return $this->success('Pricing updated successfully!', $pricing);
    }
    public function fixStructure()
    {
        try {
            $pricingPackages = Pricing::all();
            $updatedCount = 0;

            foreach ($pricingPackages as $pricing) {
                $updateData = [];
                $currentData = $pricing->toArray();

                foreach (['training', 'in_person_services'] as $field) {
                    if (array_key_exists($field, $currentData)) $updateData['$unset'][$field] = '';
                }

                $riskEvaluation = is_string($currentData['risk_evaluation'] ?? []) ? json_decode($currentData['risk_evaluation'], true) ?? [] : $currentData['risk_evaluation'] ?? [];
                if (!is_array($riskEvaluation) || !isset($riskEvaluation['pay_as_you_go'])) {
                    $updateData['$set']['risk_evaluation'] = [
                        'status' => $riskEvaluation['status'] ?? false,
                        'sessions' => $riskEvaluation['sessions'] ?? null,
                        'includes_diagnosis' => $riskEvaluation['includes_diagnosis'] ?? false,
                        'pay_as_you_go' => [
                            'unit_cost' => ['amount' => $riskEvaluation['pay_as_you_go']['unit_cost']['amount'] ?? 0, 'currency' => $riskEvaluation['pay_as_you_go']['unit_cost']['currency'] ?? $pricing->currency ?? 'USD'],
                            'min_quantity' => $riskEvaluation['pay_as_you_go']['min_quantity'] ?? 0,
                            'max_quantity' => $riskEvaluation['pay_as_you_go']['max_quantity'] ?? null
                        ]
                    ];
                }

                $fairAnalysis = is_string($currentData['fair_decision_analysis'] ?? []) ? json_decode($currentData['fair_decision_analysis'], true) ?? [] : $currentData['fair_decision_analysis'] ?? [];
                if (!is_array($fairAnalysis) || !isset($fairAnalysis['pay_as_you_go'])) {
                    $updateData['$set']['fair_decision_analysis'] = [
                        'status' => $fairAnalysis['status'] ?? false,
                        'sessions' => $fairAnalysis['sessions'] ?? null,
                        'includes_diagnosis' => $fairAnalysis['includes_diagnosis'] ?? false,
                        'pay_as_you_go' => [
                            'unit_cost' => ['amount' => $fairAnalysis['pay_as_you_go']['unit_cost']['amount'] ?? 0, 'currency' => $fairAnalysis['pay_as_you_go']['unit_cost']['currency'] ?? $pricing->currency ?? 'USD'],
                            'min_quantity' => $fairAnalysis['pay_as_you_go']['min_quantity'] ?? 0,
                            'max_quantity' => $fairAnalysis['pay_as_you_go']['max_quantity'] ?? null
                        ]
                    ];
                }

                $consultancy = is_string($currentData['online_consultancy_hours'] ?? []) ? json_decode($currentData['online_consultancy_hours'], true) ?? [] : $currentData['online_consultancy_hours'] ?? [];
                if (!is_array($consultancy) || !isset($consultancy['pay_as_you_go'])) {
                    $updateData['$set']['online_consultancy_hours'] = [
                        'status' => $consultancy['status'] ?? false,
                        'hours' => $consultancy['hours'] ?? null,
                        'pay_as_you_go' => [
                            'unit_cost' => ['amount' => $consultancy['pay_as_you_go']['unit_cost']['amount'] ?? 0, 'currency' => $consultancy['pay_as_you_go']['unit_cost']['currency'] ?? $pricing->currency ?? 'USD'],
                            'min_quantity' => $consultancy['pay_as_you_go']['min_quantity'] ?? 0,
                            'max_quantity' => $consultancy['pay_as_you_go']['max_quantity'] ?? null
                        ]
                    ];
                }

                if (!empty($updateData)) {
                    if (isset($updateData['$set'])) $pricing->update($updateData['$set']);
                    if (isset($updateData['$unset'])) {
                        foreach (array_keys($updateData['$unset']) as $field) {
                            try {
                                $pricing->unset($field);
                            } catch (\Exception $e) {
                                $attributes = $pricing->getAttributes();
                                unset($attributes[$field]);
                                $pricing->fill($attributes)->save();
                            }
                        }
                    }
                    $updatedCount++;
                }
            }
            return $this->success('Pricing structure fixed successfully', ['updated_count' => $updatedCount, 'total_packages' => $pricingPackages->count()]);
        } catch (\Exception $e) {
            return $this->error('Failed to fix pricing structure: ' . $e->getMessage(), 500);
        }
    }
}