<?php
// app/Console/Commands/ResetConsultancyUsage.php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ConsultancyService;

class ResetConsultancyUsage extends Command
{
    protected $signature = 'consultancy:reset-usage';
    protected $description = 'Reset monthly consultancy usage for eligible users';

    public function handle()
    {
        $this->info('Resetting consultancy usage...');
        
        $result = ConsultancyService::resetMonthlyUsage();
        
        if ($result['status'] === 'success') {
            $this->info($result['message']);
        } else {
            $this->error('Failed to reset usage: ' . $result['message']);
        }
    }
}

?>