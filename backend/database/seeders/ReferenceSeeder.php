<?php

namespace Database\Seeders;

use App\Models\AnneeUniversitaire;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Semestre;

class ReferenceSeeder extends SeederDemo
{
    public function run(): void
    {
        $filieres = [
            ['nom' => 'Développement Digital', 'code' => 'DD', 'description' => 'Formation aux technologies web, mobiles et API.'],
            ['nom' => 'Infrastructure Digitale', 'code' => 'ID', 'description' => 'Formation aux réseaux, systèmes et cloud computing.'],
            ['nom' => 'Gestion des Entreprises', 'code' => 'GE', 'description' => 'Formation au management, à la comptabilité et au marketing.'],
        ];
        foreach ($filieres as $filiere) {
            Filiere::firstOrCreate(['code' => $filiere['code']], $filiere);
        }

        AnneeUniversitaire::firstOrCreate(
            ['libelle' => '2026-2027'],
            [
                'date_debut' => '2026-09-01',
                'date_fin' => '2027-08-31',
                'is_active' => true,
            ]
        );

        Semestre::firstOrCreate(['numero' => 1], ['nom' => 'Semestre 1']);
        Semestre::firstOrCreate(['numero' => 2], ['nom' => 'Semestre 2']);

        $modules = [
            // Développement Digital
            ['DD', 1, 'Programmation Web', 'M101', 3, 'HTML, CSS, JavaScript et PHP.'],
            ['DD', 1, 'Bases de données relationnelles', 'M102', 3, 'Modélisation Merise et SQL.'],
            ['DD', 2, 'Développement mobile', 'M201', 3, 'Applications Android et interfaces responsive.'],
            ['DD', 2, 'API et services web', 'M202', 2, 'REST, authentification et documentation.'],
            // Infrastructure Digitale
            ['ID', 1, 'Réseaux et systèmes', 'R101', 3, 'TCP/IP, routage et commutation.'],
            ['ID', 1, 'Administration Linux', 'R102', 3, 'Serveurs, utilisateurs et scripts shell.'],
            ['ID', 2, 'Cloud computing', 'R201', 3, 'Virtualisation, containers et services cloud.'],
            ['ID', 2, 'Sécurité des réseaux', 'R202', 2, 'Pare-feu, VPN et bonnes pratiques.'],
            // Gestion des Entreprises
            ['GE', 1, 'Comptabilité générale', 'G101', 3, 'Bilan, compte de résultat et écritures.'],
            ['GE', 1, 'Management des organisations', 'G102', 2, 'Structures, leadership et communication.'],
            ['GE', 2, 'Marketing digital', 'G201', 3, 'SEO, réseaux sociaux et campagnes.'],
            ['GE', 2, 'Gestion de projet', 'G202', 2, 'Méthodes Agile et suivi de projet.'],
        ];

        foreach ($modules as [$codeFiliere, $numeroSemestre, $nom, $code, $coefficient, $description]) {
            $filiere = Filiere::where('code', $codeFiliere)->firstOrFail();
            $semestre = Semestre::where('numero', $numeroSemestre)->firstOrFail();

            Module::firstOrCreate(['code' => $code], [
                'nom' => $nom,
                'description' => $description,
                'coefficient' => $coefficient,
                'filiere_id' => $filiere->id,
                'semestre_id' => $semestre->id,
            ]);
        }
    }
}
