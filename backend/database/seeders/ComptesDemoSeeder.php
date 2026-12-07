<?php

namespace Database\Seeders;

use App\Models\AnneeUniversitaire;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Inscription;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class ComptesDemoSeeder extends SeederDemo
{
    private const MOT_DE_PASSE = 'Demo@1234';

    public function run(): void
    {
        $this->compte('Admin', 'Système', 'admin@example.com', 'administrateur');

        $enseignants = [
            ['Karim', 'Benali', 'enseignant@example.com', 'Génie logiciel et web'],
            ['Salma', 'Idrissi', 'enseignant2@example.com', 'Bases de données'],
            ['Youssef', 'Amrani', 'enseignant3@example.com', 'Réseaux et systèmes'],
            ['Nadia', 'Berrabah', 'enseignant4@example.com', 'Comptabilité et gestion'],
            ['Omar', 'Chakiri', 'enseignant5@example.com', 'Sécurité informatique'],
        ];

        foreach ($enseignants as [$prenom, $nom, $email, $specialite]) {
            $user = $this->compte($nom, $prenom, $email, 'enseignant');
            Enseignant::firstOrCreate(
                ['user_id' => $user->id],
                ['specialite' => $specialite, 'telephone' => '06'.rand(10000000, 99999999)]
            );
        }

        foreach ([
            ['Fatima', 'Zahraoui', 'jury@example.com'],
            ['Hassan', 'El Fassi', 'jury2@example.com'],
            ['Amina', 'Mansouri', 'jury3@example.com'],
        ] as [$prenom, $nom, $email]) {
            $this->compte($nom, $prenom, $email, 'jury');
        }

        $this->etudiants();
    }

    private function compte(string $nom, string $prenom, string $email, string $role): User
    {
        return User::firstOrCreate(
            ['email' => $email],
            [
                'nom' => $nom,
                'prenom' => $prenom,
                'password' => Hash::make(self::MOT_DE_PASSE),
                'role' => $role,
                'is_active' => true,
            ]
        );
    }

    private function etudiants(): void
    {
        $prenoms = ['Ayoub', 'Inès', 'Mehdi', 'Sara', 'Bilal', 'Nora', 'Amine', 'Chaima', 'Rachid', 'Lina',
            'Yanis', 'Oumaima', 'Anas', 'Widad', 'Sofiane', 'Hind', 'Zakaria', 'Meryem', 'Ayman', 'Nour',
            'Ilias', 'Salma', 'Hamza', 'Douae', 'Yassine', 'Khawla', 'Mouad', 'Imane', 'Tarik', 'Zineb'];

        $noms = ['Benali', 'Idrissi', 'Amrani', 'Berrabah', 'Chakiri', 'El Amrani', 'Haddad', 'Mansouri',
            'Zahraoui', 'Bouzid', 'Chaabi', 'Farah', 'Najmi', 'Ouahbi', 'Saidi', 'Tazi', 'Yahya', 'Zerhouni'];

        $filieres = Filiere::orderBy('id')->get();
        $semestre = Semestre::where('numero', 1)->firstOrFail();
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();

        for ($i = 0; $i < 40; $i++) {
            $nom = $noms[$i % count($noms)];
            $prenom = $prenoms[$i % count($prenoms)];
            $email = $i === 0
                ? 'etudiant@example.com'
                : 'etudiant'.($i + 1).'@example.com';

            $user = User::where('email', $email)->first();

            if (! $user) {
                $user = User::factory()->create([
                    'nom' => $nom,
                    'prenom' => $prenom,
                    'email' => $email,
                    'password' => Hash::make(self::MOT_DE_PASSE),
                    'role' => 'etudiant',
                ]);
            }

            $etudiant = Etudiant::where('user_id', $user->id)->first();

            if (! $etudiant) {
                $etudiant = Etudiant::factory()->create([
                    'user_id' => $user->id,
                    'matricule' => 'ENF-2026-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'date_naissance' => sprintf('200%d-%02d-%02d', 3 + ($i % 5), 1 + ($i % 12), 1 + ($i % 27)),
                    'telephone' => '06'.str_pad((string) (10000000 + $i * 137), 8, '0', STR_PAD_LEFT),
                ]);
            }

            // 14 étudiants en DD, 13 en ID, 13 en GE.
            $filiere = $filieres[min(2, intdiv($i, 14))];

            Inscription::firstOrCreate([
                'etudiant_id' => $etudiant->id,
                'filiere_id' => $filiere->id,
                'annee_universitaire_id' => $annee->id,
                'semestre_id' => $semestre->id,
            ]);
        }
    }
}
