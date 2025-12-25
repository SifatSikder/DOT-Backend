<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use App\Models\PackagePurchase;
use App\Models\Pricing;
use App\Models\CustomPackage;
use App\Exceptions\SubscriptionException;
use App\Services\ConsultancyService;
use Carbon\Carbon;

class SubscriptionService
{
    private const FREE_PACKAGE_PRICE = 0;
    private const STATUS_ACTIVE = 'active';
    private const STATUS_ARCHIVED = 'archived';
    private const STATUS_CAUSE_DEFAULT = 'default';


    public function archiveActivePurchases(string $userId): void
    {
        PackagePurchase::where('user_id', $userId)->where('status', self::STATUS_ACTIVE)->update(['status' => self::STATUS_ARCHIVED]);
    }

    public function createFreeSubscription(string $userId)
    {
        try {
            $pricing = Pricing::where('package_price', self::FREE_PACKAGE_PRICE)->first();
            if (!$pricing) throw new SubscriptionException('No free package available', 404);
            $purchase = $this->createPackagePurchase($userId, $pricing->_id, self::STATUS_CAUSE_DEFAULT );

            try {
                ConsultancyService::initializeForUser($userId, $purchase->pricing_package_id);
                Log::info('Consultancy initialized for free user', ['user_id' => $userId, 'custom_package_id' => $purchase->pricing_package_id]);
            } catch (\Exception $e) {
                Log::error('Failed to initialize consultancy for free user: ' . $e->getMessage());
            }
            Log::info('Free subscription created', ['user_id' => $userId, 'pricing_source_id' => $pricing->_id]);
            return $purchase->toArray();
        } catch (SubscriptionException $e) {
            Log::error('Failed to create free subscription: ' . $e->getMessage());
            throw $e;
        }
    }

    public function fetchActiveSubscriptionData(string $userId): ?array
    {
        try {
            $activePurchase = PackagePurchase::where('user_id', $userId)->where('status', 'active')->first();
            if (!$activePurchase) return null;
            $package = CustomPackage::find($activePurchase->pricing_package_id);
            if (!$package) return null;

            $invoices = $this->extractInvoicesFromPaymentDetails($activePurchase);
            return ['package' => $package,'purchase' => $activePurchase,'invoices' => $invoices];
        } catch (\Exception $e) {
            Log::error('Failed to retrieve subscription for user ID ' . $userId . ': ' . $e->getMessage());
            return null;
        }
    }

    public function extractInvoicesFromPaymentDetails(PackagePurchase $activePurchase): array
    {
        $invoices = [];
        $paymentDetails = $activePurchase->payment_details ?? [];

        foreach ($paymentDetails as $payment) {
            $invoices[] = [
                'amount' => $payment['amount'] ?? null,
                'currency' => $payment['currency'] ?? null,
                'status' => $payment['status'] ?? null,
                'purchaseDate' => $payment['created'] ?? null,
                'description' => $payment['description'] ?? null,
            ];
        }
        return $invoices;
    }

    public function createPackagePurchase($userId, $pricingPackageId, $statusCause = 'user_payment', $paymentIntent = null, $invoiceId = null, $customer = null, $subscription = null)
    {
        
        $this->archiveActivePurchases($userId);

        $expiresAt = null;
        if ($subscription && isset($subscription->current_period_end)) {
            try { 
                $expiresAt = Carbon::createFromTimestamp($subscription->current_period_end); 
            } catch (\Exception $e) { 
                $expiresAt = null; 
            }
        }

        $source = Pricing::findOrFail($pricingPackageId);
        $custom = CustomPackage::create([
            'package_name' => $source->package_name,
            'package_level' => $source->package_level,
            'package_price' => $source->package_price,
            'currency' => $source->currency,
            'risk_evaluation' => $source->risk_evaluation,
            'fair_decision_analysis' => $source->fair_decision_analysis,
            'online_consultancy_hours' => $source->online_consultancy_hours,
            'stripe_product_id' => $source->stripe_product_id,
            'stripe_price_id' => $source->stripe_price_id,
            'source_pricing_id' => $source->_id,
        ]);

        $purchase = PackagePurchase::create([
            'pricing_package_id' => $custom->_id,
            'user_id' => $userId,
            'status' => self::STATUS_ACTIVE,
            'status_cause' => $statusCause,
            'stripe_customer' => $customer?->toArray(),
            'stripe_subscription' => $subscription?->toArray(),
            'expires_at' => $expiresAt,
            'payment_details' => [],
        ]);

        if ($paymentIntent) {
            $purchase->addPayment([
                'payment_type' => 'initial_purchase',
                'payment_intent_id' => $paymentIntent->id,
                'amount' => isset($paymentIntent->amount) ? ($paymentIntent->amount / 100) : null,
                'currency' => $paymentIntent->currency ?? null,
                'status' => $paymentIntent->status ?? null,
                'created' => $paymentIntent->created ?? null,
                'stripe_invoice_id' => $invoiceId,
                'description' => "Initial purchase of {$source->package_name}",
            ]);
            $purchase->save();
        }

        return $purchase;
    }
}