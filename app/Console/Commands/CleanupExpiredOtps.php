<?php

namespace App\Console\Commands;

use App\Services\OtpService;
use Illuminate\Console\Command;

class CleanupExpiredOtps extends Command
{
    protected $signature = 'otp:cleanup';
    protected $description = 'Clean up expired OTP records from the database';

    public function handle()
    {
        $this->info('Starting OTP cleanup...');
        $deletedCount = OtpService::cleanupExpiredOtps();
        $this->info("Cleanup completed. Deleted {$deletedCount} expired OTP records.");
        return Command::SUCCESS;
    }
}
