<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crée un compte administrateur avec un mot de passe choisi, sans passer par
 * les seeders de démonstration. C'est la façon prévue d'initialiser une
 * installation de production.
 */
class CreerAdministrateur extends Command
{
    protected $signature = 'examnote:creer-admin
        {--email= : Adresse e-mail de l\'administrateur}
        {--nom= : Nom}
        {--prenom= : Prénom}';

    protected $description = 'Crée un compte administrateur (le mot de passe est saisi de façon masquée)';

    public function handle(): int
    {
        $donnees = [
            'email' => $this->option('email') ?: $this->ask('Adresse e-mail'),
            'nom' => $this->option('nom') ?: $this->ask('Nom'),
            'prenom' => $this->option('prenom') ?: $this->ask('Prénom'),
            // Toujours demandé de façon masquée : jamais en option de ligne de
            // commande, où il resterait dans l'historique du terminal.
            'password' => $this->secret('Mot de passe (8 caractères min., lettres et chiffres)'),
            'password_confirmation' => $this->secret('Confirmez le mot de passe'),
        ];

        $validateur = Validator::make($donnees, [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        if ($validateur->fails()) {
            foreach ($validateur->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'nom' => $donnees['nom'],
            'prenom' => $donnees['prenom'],
            'email' => $donnees['email'],
            'password' => Hash::make($donnees['password']),
            'role' => 'administrateur',
            'is_active' => true,
        ]);

        $this->info("Administrateur créé : {$user->email}");

        return self::SUCCESS;
    }
}
