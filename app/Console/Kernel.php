<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Aynı komutlar BC oturumunu da açık tutar. Kilit, takılan bir çalışmada 30 dakika sonra kalkar.
        $schedule->command('bc:sync-players')->everyTenMinutes()->withoutOverlapping(30);
        $schedule->command('bc:sync-sport-bets')->everyTenMinutes()->withoutOverlapping(30);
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
