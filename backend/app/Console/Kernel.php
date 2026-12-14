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
        // Supprime les jetons de connexion expirés depuis plus de 24 h (nécessite
        // la tâche cron `php artisan schedule:run` en production, voir README §10).
        $schedule->command('sanctum:prune-expired --hours=24')->daily();

        // Rappels d'examen : chaque soir, les étudiants qui ont un examen le lendemain.
        if (config('academique.rappels.actif')) {
            $schedule->command('examens:rappels')->dailyAt(config('academique.rappels.heure'))->withoutOverlapping();
        }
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
