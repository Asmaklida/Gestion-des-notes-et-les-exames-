<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Base des seeders de démonstration (comptes au mot de passe connu « Demo@1234 »
 * et données académiques fictives).
 *
 * Ils ne s'exécutent qu'en environnement local ou de test : même
 * `php artisan db:seed --force` est refusé ailleurs, y compris en production.
 * Un serveur de démonstration peut les autoriser explicitement avec
 * DEMO_SEED_AUTORISE=true dans son .env.
 */
abstract class SeederDemo extends Seeder
{
    public function __invoke(array $parameters = [])
    {
        self::verifierEnvironnement();

        return parent::__invoke($parameters);
    }

    public static function verifierEnvironnement(): void
    {
        if (app()->environment('local', 'testing') || config('app.demo_seed_autorise')) {
            return;
        }

        throw new RuntimeException(
            'Données de démonstration refusées : APP_ENV='.app()->environment().'. '
            .'Ces seeders créent des comptes au mot de passe connu. '
            .'Créez plutôt un administrateur avec « php artisan examnote:creer-admin », '
            .'ou définissez DEMO_SEED_AUTORISE=true sur un serveur de démonstration.'
        );
    }
}
