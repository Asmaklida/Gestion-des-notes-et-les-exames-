<?php

namespace App\Console\Commands;

use App\Services\RappelExamenService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Rappels de la veille : lancée chaque soir par le planificateur
 * (`php artisan schedule:run` via cron, ou `schedule:work` en local).
 */
class EnvoyerRappelsExamens extends Command
{
    protected $signature = 'examens:rappels
        {--date= : Date des examens (AAAA-MM-JJ), demain par défaut}
        {--force : Renvoyer aussi les rappels déjà envoyés}';

    protected $description = 'Prévient les étudiants de leurs examens du lendemain (cloche et e-mail)';

    public function handle(RappelExamenService $rappels): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now()->addDay();
        $resultat = $rappels->envoyerPourDate($date, (bool) $this->option('force'));

        $this->info(sprintf(
            'Examens du %s : %d examen(s), %d étudiant(s) prévenu(s).',
            $date->format('d/m/Y'), $resultat['examens'], $resultat['etudiants']
        ));

        return self::SUCCESS;
    }
}
