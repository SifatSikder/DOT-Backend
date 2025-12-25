<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Log;
use App\Models\PackagePurchase;
use Carbon\Carbon;
use Stripe\Webhook as StripeWebhook;
use Stripe\StripeClient;

class StripeWebhookController extends BaseController
{
    public function handle(Request $request)
    {
        $secret = env('STRIPE_WEBHOOK_SECRET');
        if (!$secret) {
            Log::error('Stripe webhook secret missing');
            return response()->json(['status' => 500, 'msg' => 'Webhook secret not configured'], 500);
        }

        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        try {
            $event = StripeWebhook::constructEvent($payload, $sigHeader, $secret);
        } catch (\UnexpectedValueException $e) {
            Log::warning('Invalid payload for Stripe webhook: ' . $e->getMessage());
            return response()->json(['status' => 400, 'msg' => 'Invalid payload'], 400);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            Log::warning('Invalid signature for Stripe webhook: ' . $e->getMessage());
            return response()->json(['status' => 400, 'msg' => 'Invalid signature'], 400);
        }

        $type = $event->type ?? null;
        $object = $event->data->object ?? null;

        Log::info("Stripe webhook received: {$type}", ['event_id' => $event->id ?? 'unknown']);

        $stripe = new StripeClient(env('STRIPE_SECRET_KEY'));

        try {
            switch ($type) {
                case 'invoice.payment_succeeded':
                    $this->handleInvoicePaymentSucceeded($stripe, $object);
                    break;
                case 'invoice.payment_failed':
                    $this->handleInvoicePaymentFailed($object);
                    break;
                case 'customer.subscription.updated':
                    $this->handleSubscriptionUpdated($object);
                    break;
                case 'customer.subscription.deleted':
                    $this->handleSubscriptionDeleted($object);
                    break;
                default:
                    Log::info('Unhandled Stripe event', ['type' => $type]);
            }
        } catch (\Exception $e) {
            Log::error('Stripe webhook handling error: ' . $e->getMessage(), ['type' => $type]);
            return response()->json(['status' => 500, 'msg' => 'Webhook processing error'], 500);
        }

        return response()->json(['received' => true]);
    }

    private function findPurchaseBySubscriptionOrCustomer(?string $subscriptionId, ?string $customerId): ?PackagePurchase
    {
        if (!empty($subscriptionId)) {
            $purchase = PackagePurchase::where('stripe_subscription.id', $subscriptionId)->orderBy('created_at', 'desc')->first();
            if ($purchase) return $purchase;
        }
        if (!empty($customerId)) return PackagePurchase::where('stripe_customer.id', $customerId)->orderBy('created_at', 'desc')->first();
        return null;
    }

    private function handleInvoicePaymentSucceeded(StripeClient $stripe, $invoice): void
    {
        $customerId = is_object($invoice) ? ($invoice->customer ?? null) : null;
        $subscriptionId = is_object($invoice) ? ($invoice->subscription ?? null) : null;
        $invoiceId = is_object($invoice) ? ($invoice->id ?? null) : null;
        Log::info('invoice.payment_succeeded', ['invoice' => $invoiceId,'customer' => $customerId,'subscription' => $subscriptionId]);

        $purchase = $this->findPurchaseBySubscriptionOrCustomer($subscriptionId, $customerId);
        if (!$purchase) {
            Log::warning('No matching PackagePurchase found for invoice.payment_succeeded', ['customer' => $customerId, 'subscription' => $subscriptionId]);
            return;
        }

        $subscription = null;
        if (!empty($subscriptionId)) {
            try { $subscription = $stripe->subscriptions->retrieve($subscriptionId); } catch (\Exception $e) { $subscription = null; }
        }

        if ($subscription && isset($subscription->current_period_end)) {
            try { $purchase->expires_at = Carbon::createFromTimestamp($subscription->current_period_end); } catch (\Exception $e) {}
        }
        if ($subscription) {
            $purchase->stripe_subscription = $subscription->toArray();
        }

        $paymentIntentId = is_object($invoice) ? ($invoice->payment_intent ?? null) : null;
        if ($paymentIntentId) {
            try {
                $pi = is_string($paymentIntentId) ? $stripe->paymentIntents->retrieve($paymentIntentId) : $paymentIntentId;
                $purchase->addPayment([
                    'payment_type' => 'subscription_renewal',
                    'payment_intent_id' => $pi->id,
                    'amount' => isset($pi->amount) ? ($pi->amount / 100) : null,
                    'currency' => $pi->currency ?? null,
                    'status' => $pi->status ?? null,
                    'created' => $pi->created ?? null,
                    'stripe_invoice_id' => $invoiceId,
                    'stripe_subscription_id' => $subscriptionId,
                    'description' => 'Subscription renewal payment',
                ]);
                Log::info('Added subscription renewal payment to payment_details', ['purchase_id' => $purchase->_id, 'payment_intent_id' => $pi->id, 'amount' => $pi->amount / 100, 'invoice_id' => $invoiceId]);
            } catch (\Exception $e) {
                Log::warning('Failed to retrieve payment intent for invoice', ['error' => $e->getMessage(), 'invoice' => $invoiceId]);
            }
        }
        $purchase->status = 'active';
        $purchase->save();
        Log::info('purchase.updated_after_payment', ['purchase_id' => (string)($purchase->_id ?? ''),'expires_at' => $purchase->expires_at ? $purchase->expires_at->toDateTimeString() : null]);
    }

    private function handleInvoicePaymentFailed($invoice): void
    {
        $customerId = is_object($invoice) ? ($invoice->customer ?? null) : null;
        $subscriptionId = is_object($invoice) ? ($invoice->subscription ?? null) : null;
        $invoiceId = is_object($invoice) ? ($invoice->id ?? null) : null;
        Log::warning('invoice.payment_failed', ['invoice' => $invoiceId,'customer' => $customerId,'subscription' => $subscriptionId]);
        $purchase = $this->findPurchaseBySubscriptionOrCustomer($subscriptionId, $customerId);
        if (!$purchase) return;
        Log::warning('purchase.mark_payment_failed', ['purchase_id' => (string)($purchase->_id ?? ''),'subscription' => $subscriptionId,'customer' => $customerId]);
    }

    private function handleSubscriptionUpdated($subscription): void
    {
        $subscriptionId = is_object($subscription) ? ($subscription->id ?? null) : null;
        $customerId = is_object($subscription) ? ($subscription->customer ?? null) : null;
        $status = is_object($subscription) ? ($subscription->status ?? null) : null;
        Log::info('customer.subscription.updated', ['subscription' => $subscriptionId,'customer' => $customerId,'status' => $status]);
        $purchase = $this->findPurchaseBySubscriptionOrCustomer($subscriptionId, $customerId);
        if (!$purchase) return;

        if (isset($subscription->current_period_end)) {
            try { $purchase->expires_at = Carbon::createFromTimestamp($subscription->current_period_end); } catch (\Exception $e) {}
        }
        $purchase->stripe_subscription = is_object($subscription) ? $subscription->toArray() : $purchase->stripe_subscription;

        $purchase->status = in_array($status, ['active', 'trialing', 'past_due']) ? 'active' : 'archived';

        $purchase->save();
        Log::info('purchase.updated_after_subscription', ['purchase_id' => (string)($purchase->_id ?? ''),'expires_at' => $purchase->expires_at ? $purchase->expires_at->toDateTimeString() : null,'status' => $purchase->status]);
    }

    private function handleSubscriptionDeleted($subscription): void
    {
        $subscriptionId = is_object($subscription) ? ($subscription->id ?? null) : null;
        $customerId = is_object($subscription) ? ($subscription->customer ?? null) : null;
        $purchase = $this->findPurchaseBySubscriptionOrCustomer($subscriptionId, $customerId);
        if (!$purchase) return;

        $purchase->status = 'archived';
        if (empty($purchase->expires_at) || $purchase->expires_at->isFuture()) {
            $purchase->expires_at = now();
        }
        $purchase->save();
    }
}

