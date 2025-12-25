<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Pricing;
use App\Models\PackagePurchase;
use App\Models\CustomPackage;
use Illuminate\Support\Facades\Log;
use App\Services\ConsultancyService;


class GenerateSubscriptions extends Command
{
    protected $signature = 'Generate:Subscriptions';
    protected $description = 'Generate free subscriptions for all users';

    public function handle(): void
    {
        try {
            $package = Pricing::where('package_price', 0)->first(); // adjust constant if needed
            if (!$package) {
                Log::error('No free package found');
                $this->error('No free package available.');
                return;
            }

            $users = User::all();
            $successCount = 0;
            $failedUsers = [];

            foreach ($users as $user) {
                try {
                    $existingPurchase = PackagePurchase::where('user_id', $user->_id)->where('status', 'active')->first();

                    if ($existingPurchase) {
                        $existingCustomPackage = CustomPackage::find($existingPurchase->pricing_package_id);
                        if ($existingCustomPackage && $existingCustomPackage->package_price == 0) {
                            Log::info('User already has active free subscription, skipping', ['user_id' => $user->_id]);
                            continue;
                        }
                    }

                    PackagePurchase::where('user_id', $user->_id)->where('status', 'active')->update(['status' => 'archived']);
                    $custom = CustomPackage::create([
                        'package_name' => $package->package_name,
                        'package_level' => $package->package_level,
                        'package_price' => $package->package_price,
                        'currency' => $package->currency,
                        'risk_evaluation' => $package->risk_evaluation,
                        'fair_decision_analysis' => $package->fair_decision_analysis,
                        'online_consultancy_hours' => $package->online_consultancy_hours,
                        'stripe_product_id' => $package->stripe_product_id,
                        'stripe_price_id' => $package->stripe_price_id,
                        'source_pricing_id' => $package->_id,
                    ]);
                    PackagePurchase::create(['pricing_package_id' => $custom->_id,'user_id' => $user->_id,'status' => 'active','status_cause' => 'default','payment_details' => null,'stripe_customer' => null]);
                    try {
                        ConsultancyService::initializeForUser($user->_id, $custom->_id);
                        Log::info('Consultancy initialized for existing user', ['user_id' => $user->_id, 'custom_package_id' => $custom->_id]);
                    } catch (\Exception $e) {
                        Log::error('Failed to initialize consultancy for existing user: ' . $e->getMessage());
                    }
                    Log::info('Free subscription created', ['user_id' => $user->_id]);
                    $successCount++;
                } catch (\Exception $e) {
                    Log::error("Failed for user {$user->_id}: " . $e->getMessage());
                    $failedUsers[] = $user->_id;
                }
            }
            $skippedCount = $users->count() - $successCount - count($failedUsers);
            $this->info("✅ Subscriptions generated successfully for $successCount users.");
            if ($skippedCount > 0) $this->info("ℹ️ Skipped $skippedCount users who already have active free subscriptions.");
            if (!empty($failedUsers)) $this->warn("⚠️ Failed for user IDs: " . implode(', ', $failedUsers));
        } catch (\Exception $e) {
            Log::error('Global subscription failure: ' . $e->getMessage());
            $this->error('Something went wrong: ' . $e->getMessage());
        }
    }
}

