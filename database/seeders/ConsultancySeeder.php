<?php

// database/seeders/ConsultancySeeder.php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ConsultancySlot;
use App\Models\ConsultancyUsage;
use App\Models\User;
use App\Models\Pricing;
use App\Models\CustomPackage;
use App\Models\PackagePurchase;
use Carbon\Carbon;

class ConsultancySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Creating consultancy slots...');
        

        $slots = [
            [
                'date' => Carbon::now()->addDays(1)->format('Y-m-d'),
                'start_time' => Carbon::now()->addDays(1)->setHour(9)->setMinute(0),
                'end_time' => Carbon::now()->addDays(1)->setHour(10)->setMinute(0),
                'duration_minutes' => 60,
                'type' => 'online',
                'max_capacity' => 1,
                'is_active' => true,
                'created_by_admin' => 'seeder',
                'notes' => 'Online consultation session'
            ],
            [
                'date' => Carbon::now()->addDays(1)->format('Y-m-d'),
                'start_time' => Carbon::now()->addDays(1)->setHour(14)->setMinute(0),
                'end_time' => Carbon::now()->addDays(1)->setHour(15)->setMinute(0),
                'duration_minutes' => 60,
                'type' => 'in_person',
                'location' => 'Main Office',
                'country' => 'United States',
                'city' => 'New York',
                'address' => '123 Business Avenue',
                'max_capacity' => 3,
                'is_active' => true,
                'created_by_admin' => 'seeder',
                'notes' => 'In-person consultation session'
            ],
            [
                'date' => Carbon::now()->addDays(2)->format('Y-m-d'),
                'start_time' => Carbon::now()->addDays(2)->setHour(11)->setMinute(0),
                'end_time' => Carbon::now()->addDays(2)->setHour(12)->setMinute(30),
                'duration_minutes' => 90,
                'type' => 'online',
                'max_capacity' => 1,
                'is_active' => true,
                'created_by_admin' => 'seeder',
                'notes' => 'Extended online session'
            ],
            [
                'date' => Carbon::now()->addDays(3)->format('Y-m-d'),
                'start_time' => Carbon::now()->addDays(3)->setHour(16)->setMinute(0),
                'end_time' => Carbon::now()->addDays(3)->setHour(17)->setMinute(0),
                'duration_minutes' => 60,
                'type' => 'online',
                'max_capacity' => 1,
                'is_active' => true,
                'created_by_admin' => 'seeder',
                'notes' => 'Afternoon online session'
            ]
        ];

        foreach ($slots as $slotData) {
            ConsultancySlot::create($slotData);
        }

        $this->command->info('Created ' . count($slots) . ' consultancy slots.');

        // Initialize consultancy usage for existing users
        $this->command->info('Initializing consultancy usage for users...');
        
        $users = User::all();
        $packages = Pricing::all();
        
        if ($packages->isEmpty()) {
            $this->command->warn('No pricing packages found. Creating sample package...');
            

            $samplePackage = Pricing::create([
                'package_name' => 'Gold Package',
                'package_level' => 3,
                'package_price' => 99.99,
                'currency' => 'USD',
                'online_consultancy_hours' => [
                    'status' => true,
                    'hours' => 5,
                    'pay_as_you_go' => [
                        'unit_cost' => ['amount' => 50, 'currency' => 'USD'],
                        'min_quantity' => 1,
                        'max_quantity' => 10
                    ]
                ],
                'risk_evaluation' => [
                    'status' => true,
                    'sessions' => 10,
                    'includes_diagnosis' => true,
                    'pay_as_you_go' => [
                        'unit_cost' => ['amount' => 100, 'currency' => 'USD'],
                        'min_quantity' => 1,
                        'max_quantity' => 5
                    ]
                ],
                'fair_decision_analysis' => [
                    'status' => true,
                    'sessions' => 5,
                    'includes_diagnosis' => false,
                    'pay_as_you_go' => [
                        'unit_cost' => ['amount' => 75, 'currency' => 'USD'],
                        'min_quantity' => 1,
                        'max_quantity' => 3
                    ]
                ],
            ]);
            
            $packages = collect([$samplePackage]);
        }

        $usageCount = 0;

        foreach ($users as $user) {
            // Check if user already has consultancy usage
            $existingUsage = ConsultancyUsage::where('user_id', $user->_id)->first();
            $userPurchaseDetails = PackagePurchase::where('user_id', $user->_id)->where('status', 'active')->first();
            $userPackage = $userPurchaseDetails ? CustomPackage::find($userPurchaseDetails->pricing_package_id) : null;
            
            if (!$existingUsage && $userPackage) {
                // Calculate consultancy hours from package
                $onlineHours = (int)($userPackage->online_consultancy_hours ?? 2);
                $totalMinutes = $onlineHours * 60;

                ConsultancyUsage::create([
                    'user_id' => $user->_id,
                    'package_id' => $userPackage->_id,
                    'total_hours_allocated' => $onlineHours,
                    'total_minutes_allocated' => $totalMinutes,
                    'used_minutes' => 0,
                    'remaining_minutes' => $totalMinutes,
                    'reset_date' => Carbon::now()->addYear(),
                ]);
                
                $usageCount++;
            }
        }

        $this->command->info("Initialized consultancy usage for {$usageCount} users.");
        $this->command->info('Consultancy seeder completed successfully!');
    }
}