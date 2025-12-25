<?php
// app/Console/Commands/ConsultancyReminders.php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ConsultancyService;

class ConsultancyReminders extends Command
{
    protected $signature = 'consultancy:send-reminders';
    protected $description = 'Send reminder notifications for upcoming consultancy sessions';

    public function handle()
    {
        $this->info('Sending consultancy session reminders...');
        
        $result = ConsultancyService::sendUpcomingSessionReminders();
        
        if ($result['status'] === 'success') {
            $this->info($result['message']);
        } else {
            $this->error('Failed to send reminders: ' . $result['message']);
        }
    }
}
?>