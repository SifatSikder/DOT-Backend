<?php

namespace App\Listeners;

use App\Events\EvaluationCompleted;
use App\Services\NotificationService;

class SendEvaluationNotification
{
    public function handle(EvaluationCompleted $event)
    {
        NotificationService::evaluationCompleted(
            $event->evaluation->user_id,
            $event->evaluation->project['name'],
            $event->evaluation->_id
        );
    }
}
