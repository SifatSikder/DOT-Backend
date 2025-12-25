<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Log;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Check for subscription expiry and send user engagement notifications daily at 9 AM
        $schedule->command('notify:subscription-expiry')
                 ->dailyAt('09:00')
                 ->name('subscription-notifications')
                 ->description('Send subscription expiry and user engagement notifications');

        // Clean up old notifications (optional - keeps only last 30 days)
        $schedule->call(function () {
            \App\Models\Notification::where('created_at', '<', now()->subDays(30))->delete();
        })->daily()->name('cleanup-old-notifications');

        // Send weekly digest of user activity (optional)
        $schedule->call(function () {
            $this->sendWeeklyDigest();
        })->weekly()->sundays()->at('10:00');

                // Send consultancy reminders daily at 9 AM
        $schedule->command('consultancy:send-reminders')
                 ->dailyAt('09:00')
                 ->name('consultancy-reminders')
                 ->description('Send consultancy session reminders');

        // Reset monthly usage on the first day of each month
        $schedule->command('consultancy:reset-usage')
                 ->monthlyOn(1, '00:00')
                 ->name('consultancy-usage-reset')
                 ->description('Reset monthly consultancy usage');

        // Clean up expired OTP records daily
        $schedule->command('otp:cleanup')
                 ->daily()
                 ->at('02:00')
                 ->name('otp-cleanup')
                 ->description('Clean up expired OTP records')
                 ->onSuccess(function () { Log::info('OTP cleanup scheduled task completed successfully');})
                 ->onFailure(function () { Log::error('OTP cleanup scheduled task failed');});
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
    
    /**
     * Send weekly digest notifications
     */
    private function sendWeeklyDigest()
    {
        try {
            $users = \App\Models\User::where('subscription_type', 'premium')
                ->where('updated_at', '>=', now()->subDays(7))
                ->get();

            foreach ($users as $user) {
                // Get user's weekly stats
                $weeklyEvaluations = \App\Models\Evaluation::where('user_id', $user->_id)
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count();

                if ($weeklyEvaluations > 0) {
                    $message = "This week you completed {$weeklyEvaluations} evaluation(s). Keep up the great work!";

                    \App\Services\NotificationService::create(
                        $user->_id,
                        'Your Weekly AI Safety Progress',
                        $message,
                        'weekly_digest',
                        '/portal/dashboard',
                        [
                            'evaluations' => $weeklyEvaluations,
                            'week_start' => now()->subDays(7)->toDateString()
                        ]
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to send weekly digest: ' . $e->getMessage());
        }
    }
}