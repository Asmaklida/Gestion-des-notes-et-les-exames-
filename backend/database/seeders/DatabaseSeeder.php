<?php

namespace Database\Seeders;

/** Jeu de démonstration complet : refusé hors local/testing (voir SeederDemo). */
class DatabaseSeeder extends SeederDemo
{
    public function run(): void
    {
        // Données de démonstration : pas d'e-mail « Résultats publiés » (la cloche suffit).
        config(['academique.notifications.email_resultats' => false]);

        $this->call([
            ReferenceSeeder::class,
            ComptesDemoSeeder::class,
            DonneesAcademiquesSeeder::class,
            DeliberationSeeder::class,
            JournalDemoSeeder::class,
        ]);
    }
}
