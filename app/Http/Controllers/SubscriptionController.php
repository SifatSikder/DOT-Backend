<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\Pricing;
use App\Services\SubscriptionService;
use App\Utils\ResponseFormatter;
use App\Exceptions\SubscriptionException;
use Stripe\StripeClient;
use App\Services\NotificationService;
use App\Services\ConsultancyService;
use App\Models\CustomPackage;
use App\Models\PackagePurchase;
use App\Models\ProcessedPayment;

class SubscriptionController extends BaseController
{
    private $subscriptionService;
    private $stripe;

    public function __construct(SubscriptionService $subscriptionService, StripeClient $stripe)
    {
        $this->subscriptionService = $subscriptionService;
        $this->stripe = $stripe;
    }

    public function createCheckoutSession(Request $request)
    {
        $user = Auth::user();
        if (!$user) return ResponseFormatter::error('User not authenticated', 401);
        $validated = $request->validate(['pkg.stripe_price_id' => 'required|string']);

        try {
            $session = $this->createStripeSession($user, $validated['pkg']['stripe_price_id']);
            Log::info('Created checkout session', ['session_id' => $session->id]);
            return ResponseFormatter::success('Checkout session created', ['url' => $session->url]);
        } catch (SubscriptionException $e) {
            Log::error('Failed to create checkout session: ' . $e->getMessage());
            return ResponseFormatter::error($e->getMessage(), $e->getCode());
        }
    }

    public function handleCheckoutSuccess(Request $request)
    {
        $user = Auth::user();
        if (!$user) return ResponseFormatter::error('User not authenticated', 401);
        $validated = $request->validate(['session_id' => 'required|string']);

        try {
            $session = $this->stripe->checkout->sessions->retrieve($validated['session_id'], ['expand' => ['line_items.data.price', 'subscription', 'subscription.latest_invoice.payment_intent']]);
            $customer = $session->customer ? $this->stripe->customers->retrieve($session->customer) : null;

            $paymentIntent = null;
            $invoiceId = null;

            if (!empty($session->subscription) && !empty($session->subscription->latest_invoice)) {
                $invoice = $session->subscription->latest_invoice;
                $invoiceId = is_string($invoice) ? $invoice : $invoice->id;

                if (!empty($invoice->payment_intent)) {
                    $pi = $invoice->payment_intent;
                    $paymentIntent = is_string($pi) ? $this->stripe->paymentIntents->retrieve($pi) : $pi;
                }
            }

            $subscription = null;
            if (!empty($session->subscription)) {
                $subscription = is_string($session->subscription) ? $this->stripe->subscriptions->retrieve($session->subscription) : $session->subscription;
            }

            $stripePriceId = $session->line_items->data[0]->price->id;

            $pricing = Pricing::where('stripe_price_id', $stripePriceId)->first();
            if (!$pricing) throw new SubscriptionException('Package not found', 404);
            $packagePurchase = $this->subscriptionService->createPackagePurchase($user->_id, $pricing->_id, 'user_payment', $paymentIntent, $invoiceId, $customer, $subscription);

            try {
                ConsultancyService::initializeForUser($user->_id, $packagePurchase->pricing_package_id);
                Log::info('Consultancy initialized for user', ['user_id' => $user->_id, 'custom_package_id' => $packagePurchase->pricing_package_id]);
            } catch (\Exception $e) {
                Log::error('Failed to initialize consultancy: ' . $e->getMessage());
            }
            NotificationService::subscriptionActivated($user->_id,$pricing->package_name);
            NotificationService::create($user->_id, 'Premium Features Unlocked', 'Your premium subscription is now active! Enjoy unlimited evaluations, AI insights, certificate downloads, and priority support.', 'premium_activated', '/portal/dashboard', ['package_name' => $pricing->package_name, 'activated_at' => now()->toDateTimeString()]);

            $customPackage = CustomPackage::find($packagePurchase->pricing_package_id);
            $responseData = ['user' => $user,'package' => $customPackage?->toArray(),'package_purchase' => $packagePurchase];
            return ResponseFormatter::success('Payment completed', $responseData);
        } catch (SubscriptionException $e) {
            Log::error('Failed to process checkout session: ' . $e->getMessage());
            NotificationService::create($user->_id, 'Payment Processing Issue', 'There was an issue processing your subscription payment. Please try again or contact support.', 'payment_failed', '/subscribe', ['error' => $e->getMessage()]);
            return ResponseFormatter::error($e->getMessage(), $e->getCode());
        }
    }

    public function cancelSubscription(Request $request)
    {
        try {
            $user = Auth::user();
            if (!$user) return ResponseFormatter::error('User not authenticated', 401);

            $activePurchase = PackagePurchase::where('user_id', $user->_id)->where('status', 'active')->first();
            if (!$activePurchase) return ResponseFormatter::error('No active subscription found', 404);

            $customPackage = CustomPackage::find($activePurchase->pricing_package_id);
            if (!$customPackage || $customPackage->package_price <= 0) return ResponseFormatter::error('You are already on a free plan', 400);

            $stripeSubscriptionId = null;
            if (isset($activePurchase->stripe_subscription['id'])) {
                $stripeSubscriptionId = $activePurchase->stripe_subscription['id'];
            }

            if ($stripeSubscriptionId) {
                try {
                    $this->stripe->subscriptions->cancel($stripeSubscriptionId);
                    Log::info('Stripe subscription cancelled', ['subscription_id' => $stripeSubscriptionId, 'user_id' => $user->_id]);
                } catch (\Exception $e) {
                    Log::error('Failed to cancel Stripe subscription: ' . $e->getMessage(), ['subscription_id' => $stripeSubscriptionId, 'user_id' => $user->_id]);
                }
            }

            $freePackage = Pricing::where('package_price', 0)->where('package_type', '!=', 'company')->first();
            if (!$freePackage) {
                Log::error('No free package found for user subscription cancellation');
                return ResponseFormatter::error('Unable to process cancellation. Please contact support.', 500);
            }

            $packagePurchase = $this->subscriptionService->createPackagePurchase($user->_id, $freePackage->_id, 'subscription_cancelled');

            try {
                ConsultancyService::initializeForUser($user->_id, $packagePurchase->pricing_package_id);
                Log::info('Consultancy initialized for cancelled user', ['user_id' => $user->_id, 'custom_package_id' => $packagePurchase->pricing_package_id]);
            } catch (\Exception $e) {
                Log::error('Failed to initialize consultancy after cancellation: ' . $e->getMessage());
            }

            NotificationService::create($user->_id, 'Subscription Cancelled', 'Your subscription has been cancelled and you have been moved to the free plan. Thank you for being a valued customer.', 'subscription_cancelled', '/portal/subscription', ['cancelled_at' => now()->toDateTimeString()]);
            NotificationService::create($user->_id, 'We\'d Love Your Feedback', 'Sorry to see you go! Please let us know how we can improve RaiDOT to serve you better.', 'feedback_request', '/portal/feedback', ['type' => 'cancellation_feedback']);

            $newCustomPackage = CustomPackage::find($packagePurchase->pricing_package_id);
            return ResponseFormatter::success('Subscription cancelled successfully. You have been moved to the free plan.', ['package' => $newCustomPackage?->toArray()]);
        } catch (\Exception $e) {
            Log::error('Failed to cancel subscription: ' . $e->getMessage());
            return ResponseFormatter::error('Failed to cancel subscription', 500);
        }
    }

    private function createStripeSession($user, string $stripePriceId): \Stripe\Checkout\Session
    {
        try {
            return $this->stripe->checkout->sessions->create([
                'customer_email' => $user->email,
                'client_reference_id' => $user->id,
                'line_items' => [['price' => $stripePriceId, 'quantity' => 1]],
                'mode' => 'subscription',
                'allow_promotion_codes' => true,
                'success_url' => env('FRONTEND_URL') . '/subscribe/success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => env('FRONTEND_URL') . '/subscribe/cancel',
            ]);
        } catch (\Exception $e) {
            throw new SubscriptionException('Failed to create checkout session: ' . $e->getMessage(), 500);
        }
    }

    public function getSubscription(Request $request)
    {
        $user = Auth::user();
        if (!$user) return ResponseFormatter::error('User not authenticated', 401);
        $activeSubscriptionData = $this->subscriptionService->fetchActiveSubscriptionData($user->_id);
        if (!$activeSubscriptionData) return ResponseFormatter::error('No active subscription found', 404);
        return ResponseFormatter::success('Active subscription retrieved', $activeSubscriptionData);
    }

    private function getServiceDisplayName(string $serviceType): string
    {
        return match($serviceType) {
            'risk_evaluation' => 'Risk Evaluation',
            'fair_decision_analysis' => 'Fairness Analysis',
            'online_consultancy_hours' => 'Online Consultancy Hours',
            default => ucfirst(str_replace('_', ' ', $serviceType))
        };
    }

    private function createAdditionalServicesStripeSession($user, array $services): \Stripe\Checkout\Session
    {
        try {
            $lineItems = array_map(function ($s) {
                $name = $this->getServiceDisplayName($s['service_type']);
                return [
                    'price_data' => [
                        'currency' => strtolower($s['currency']),
                        'product_data' => ['name' => $name, 'description' => 'Additional ' . $name . ' sessions'],
                        'unit_amount' => (int)($s['unit_cost'] * 100),
                    ],
                    'quantity' => $s['quantity'],
                ];
            }, $services);

            return $this->stripe->checkout->sessions->create([
                'customer_email' => $user->email,
                'client_reference_id' => $user->_id,
                'line_items' => $lineItems,
                'mode' => 'payment',
                'success_url' => env('FRONTEND_URL') . '/portal/subscription/purchase-success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => env('FRONTEND_URL') . '/portal/subscription',
                'metadata' => [
                    'type' => 'additional_services',
                    'user_id' => $user->_id,
                    'services_count' => count($services)
                ]
            ]);
        } catch (\Exception $e) {
            throw new \Exception('Failed to create additional services checkout session: ' . $e->getMessage());
        }
    }

    public function purchaseAdditionalServices(Request $request)
    {
        $user = Auth::user();
        if (!$user) return ResponseFormatter::error('User not authenticated', 401);

        $validated = $request->validate([
            'services' => 'required|array|min:1',
            'services.*.service_type' => 'required|string|in:risk_evaluation,fair_decision_analysis,online_consultancy_hours',
            'services.*.quantity' => 'required|integer|min:1',
            'services.*.unit_cost' => 'required|numeric|min:0',
            'services.*.currency' => 'required|string|size:3',
            'services.*.total' => 'required|numeric|min:0'
        ]);

        try {
            $subscriptionData = $this->subscriptionService->fetchActiveSubscriptionData($user->_id);
            if (!$subscriptionData || $subscriptionData['package']['package_price'] <= 0) return ResponseFormatter::error('Additional services are only available for paid subscription users', 403);

            $session = $this->createAdditionalServicesStripeSession($user, $validated['services']);
            Log::info("Created additional services checkout session: session_id={$session->id}, user_id={$user->_id}, services=" . json_encode($validated['services']));

            return ResponseFormatter::success('Checkout session created', ['checkout_url' => $session->url]);
        } catch (\Exception $e) {
            Log::error("Failed to create additional services checkout session: {$e->getMessage()}");
            return ResponseFormatter::error('Failed to create checkout session: ' . $e->getMessage(), 500);
        }
    }

    private function mapDisplayNameToServiceType(string $displayName): ?string
    {
        return match($displayName) {
            'Risk Evaluation' => 'risk_evaluation',
            'Fairness Analysis' => 'fair_decision_analysis',
            'Online Consultancy Hours' => 'online_consultancy_hours',
            default => null
        };
    }

    private function incrementPackageService($package, string $serviceType, int $quantity): void
    {
        switch ($serviceType) {
            case 'risk_evaluation':
                if (isset($package->risk_evaluation)) {
                    $riskEval = $package->risk_evaluation;
                    $riskEval['sessions'] = ($riskEval['sessions'] ?? 0) + $quantity;
                    $package->risk_evaluation = $riskEval;
                }
                break;
            case 'fair_decision_analysis':
                if (isset($package->fair_decision_analysis)) {
                    $fairAnalysis = $package->fair_decision_analysis;
                    $fairAnalysis['sessions'] = ($fairAnalysis['sessions'] ?? 0) + $quantity;
                    $package->fair_decision_analysis = $fairAnalysis;
                }
                break;
            case 'online_consultancy_hours':
                if (isset($package->online_consultancy_hours)) {
                    $consultancy = $package->online_consultancy_hours;
                    $consultancy['hours'] = ($consultancy['hours'] ?? 0) + $quantity;
                    $package->online_consultancy_hours = $consultancy;
                }
                break;
        }
    }

    private function updateUserPackageWithAdditionalServices(string $userId, $stripeSession): void
    {
        try {
            $activePurchase = PackagePurchase::where('user_id', $userId)->where('status', 'active')->first();
            if (!$activePurchase) throw new \Exception('No active package found for user');

            $customPackage = CustomPackage::find($activePurchase->pricing_package_id);
            if (!$customPackage) throw new \Exception('Custom package not found');

            $purchasedServices = [];
            $totalAmount = $stripeSession->amount_total / 100;

            foreach ($stripeSession->line_items->data as $lineItem) {
                $productName = is_object($lineItem->price->product) ? $lineItem->price->product->name : $this->stripe->products->retrieve($lineItem->price->product)->name;
                $quantity = $lineItem->quantity;
                $unitAmount = $lineItem->price->unit_amount / 100;
                if ($serviceType = $this->mapDisplayNameToServiceType($productName)) $purchasedServices[] = ['service_type' => $serviceType, 'quantity' => $quantity, 'unit_cost' => $unitAmount, 'total' => $quantity * $unitAmount];
            }
            foreach ($purchasedServices as $service) $this->incrementPackageService($customPackage, $service['service_type'], $service['quantity']);
            $customPackage->save();
            
            $activePurchase->addPayment([
                'payment_type' => 'additional_services',
                'payment_intent_id' => $stripeSession->payment_intent->id ?? null,
                'amount' => $totalAmount,
                'currency' => strtoupper($stripeSession->currency),
                'status' => 'succeeded',
                'created' => time(),
                'stripe_session_id' => $stripeSession->id,
                'services' => $purchasedServices,
                'description' => 'Additional services purchase: ' . implode(', ', array_map(function($service) {
                    return $service['quantity'] . ' ' . $service['service_type'];
                }, $purchasedServices)),
            ]);
            $activePurchase->save();

            Log::info("Updated user package with additional services: user_id={$userId}, package_id={$customPackage->_id}, total_amount={$totalAmount}, services=" . json_encode($purchasedServices));
        } catch (\Exception $e) {
            Log::error('Failed to update user package with additional services: ' . $e->getMessage());
            throw $e;
        }
    }

    public function handleAdditionalServicesSuccess(Request $request)
    {
        $user = Auth::user();
        if (!$user) return ResponseFormatter::error('User not authenticated', 401);
        $validated = $request->validate(['session_id' => 'required|string']);

        try {
            $processedPayment = ProcessedPayment::where('stripe_session_id', $validated['session_id'])->where('user_id', $user->_id)->first();
            if ($processedPayment) {
                Log::warning('Attempted to process already completed session', ['session_id' => $validated['session_id'], 'user_id' => $user->_id]);
                return ResponseFormatter::error('This payment has already been processed', 400);
            }
            $session = $this->stripe->checkout->sessions->retrieve($validated['session_id'], ['expand' => ['line_items.data.price', 'payment_intent']]);
            if ($session->payment_status !== 'paid') return ResponseFormatter::error('Payment not completed', 400);
            if ($session->client_reference_id !== $user->_id) {
                Log::warning('Session user mismatch', ['session_id' => $validated['session_id'], 'session_user' => $session->client_reference_id, 'current_user' => $user->_id]);
                return ResponseFormatter::error('Invalid session', 403);
            }
            if (!isset($session->metadata['type']) || $session->metadata['type'] !== 'additional_services') return ResponseFormatter::error('Invalid session type', 400);
            if (time() - $session->created > 86400) {
                Log::warning('Attempted to process expired session', ['session_id' => $validated['session_id'], 'user_id' => $user->_id, 'session_age_hours' => (time() - $session->created) / 3600]);
                return ResponseFormatter::error('Session has expired', 400);
            }

            $this->updateUserPackageWithAdditionalServices($user->_id, $session);
            ProcessedPayment::create(['user_id' => $user->_id, 'stripe_session_id' => $session->id, 'payment_type' => 'additional_services', 'amount' => $session->amount_total / 100, 'currency' => $session->currency, 'processed_at' => date('c')]);
            Log::info('Additional services purchase completed', ['session_id' => $session->id, 'user_id' => $user->_id, 'amount' => $session->amount_total / 100]);
            return ResponseFormatter::success('Additional services purchased successfully', ['session_id' => $session->id, 'amount' => $session->amount_total / 100, 'currency' => $session->currency, 'user' => $user, 'package' => $this->subscriptionService->fetchActiveSubscriptionData($user->_id)['package']]);

        } catch (\Exception $e) {
            Log::error('Failed to process additional ser`vices payment: ' . $e->getMessage());
            return ResponseFormatter::error('Failed to process payment: ' . $e->getMessage(), 500);
        }
    }
}