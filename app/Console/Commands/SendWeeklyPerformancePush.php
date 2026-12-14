<?php

namespace App\Console\Commands;

use App\Services\WeeklyPerformancePushService;
use Illuminate\Console\Command;

class SendWeeklyPerformancePush extends Command
{
    protected $signature = 'performance:send-weekly-push';
    protected $description = 'Send Friday and Saturday evidence reminders to active mobile installations';

    public function handle(WeeklyPerformancePushService $service): int
    {
        $count = $service->send(now());
        $this->info("Sent reminders to {$count} users.");
        return self::SUCCESS;
    }
}
