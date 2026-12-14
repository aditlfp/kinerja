<?php

namespace App\Console;

use App\Models\Absensi;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Spatie\LaravelIgnition\Recorders\LogRecorder\LogMessage;
class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('performance:send-weekly-push')
            ->fridays()->at('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();
        $schedule->command('performance:send-weekly-push')
            ->saturdays()->at('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();
        // // $schedule->command('inspire')->hourly();
        // $schedule->command('app:absen-update')->everyMinute();
        // $schedule->command('app:delete-image');
        // $schedule->command('app:point-update')->everyTwoMinutes();
        // $schedule->command('app:notification')->everyTwoMinutes();
        // $schedule->command('app:mail-send')
        //     ->everyMinute()
        //     ->weekdays();
        
        
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');

    }
}
