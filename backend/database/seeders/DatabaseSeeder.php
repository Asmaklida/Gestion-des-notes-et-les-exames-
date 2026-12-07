<?php

namespace Database\Seeders;

/** Jeu de démonstration complet : refusé hors local/testing (voir SeederDemo). */
class DatabaseSeeder extends SeederDemo
{
    public function run(): void
    {
        $this->call([
            ReferenceSeeder::class,
            ComptesDemoSeeder::class,
            DonneesAcademiquesSeeder::class,
            DeliberationSeeder::class,
        ]);
    }
}
