<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PackagePurchase;
use App\Models\Pricing;
use App\Models\CustomPackage;
use Illuminate\Support\Facades\Log;

class MigrateCustomPackages extends Command
{
    protected $signature = 'migrate:custom-packages {--dry-run}';
    protected $description = 'Backfill PackagePurchase.pricing_package_id to point to per-user CustomPackage records';

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $this->info(($dry ? '[DRY RUN] ' : '') . 'Starting migration of PackagePurchase to CustomPackage...');

        $migrated = 0; $skipped = 0; $failed = 0;

        $purchases = PackagePurchase::all();
        foreach ($purchases as $purchase) {
            try {
                $existingCustom = CustomPackage::find($purchase->pricing_package_id);
                if ($existingCustom) { $skipped++; continue; }

                $source = Pricing::find($purchase->pricing_package_id);
                if (!$source) { $skipped++; continue; }

                if ($dry) {
                    $this->line("Would create CustomPackage for purchase {$purchase->_id} from pricing {$source->_id}");
                    $migrated++;
                    continue;
                }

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

                $purchase->pricing_package_id = $custom->_id;
                $purchase->save();
                $migrated++;
            } catch (\Exception $e) {
                $failed++;
                Log::error('Failed to migrate purchase', ['purchase_id' => (string)($purchase->_id ?? ''), 'error' => $e->getMessage()]);
            }
        }

        $this->info("Migration complete. migrated={$migrated}, skipped={$skipped}, failed={$failed}");
        return 0;
    }
}

