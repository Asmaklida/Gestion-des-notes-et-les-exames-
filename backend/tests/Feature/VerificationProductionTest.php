<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VerificationProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_configuration_de_developpement_est_refusee(): void
    {
        $this->seed(); // comptes de démonstration au mot de passe public
        config([
            'app.env' => 'local',
            'app.debug' => true,
            'app.frontend_url' => 'http://localhost:5173',
            'cors.allowed_origins' => ['*'],
            'mail.default' => 'log',
        ]);

        $this->artisan('examnote:verifier-production')
            ->expectsOutputToContain('mettez APP_ENV=production')
            ->expectsOutputToContain('les erreurs exposeraient code et secrets')
            ->expectsOutputToContain('adresse publique en https:// attendue')
            ->expectsOutputToContain('compte(s) avec le mot de passe public')
            ->expectsOutputToContain('aucun e-mail ne part')
            ->assertFailed();
    }

    public function test_des_reglages_de_production_sont_acceptes(): void
    {
        User::factory()->create([
            'email' => 'direction@est-agadir.ma',
            'role' => 'administrateur',
            'is_active' => true,
            'password' => Hash::make('Un-Vrai-Secret-2027'),
        ]);
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => 'https://api.notes.est-agadir.ma',
            'app.frontend_url' => 'https://notes.est-agadir.ma',
            'cors.allowed_origins' => ['https://notes.est-agadir.ma'],
            'mail.default' => 'smtp',
            'mail.from.address' => 'notes@est-agadir.ma',
        ]);

        // La base de test (SQLite, ou MySQL root en CI) n'est pas celle d'un
        // serveur : on vérifie les autres points un par un.
        $this->artisan('examnote:verifier-production')
            ->expectsOutputToContain('https://notes.est-agadir.ma')
            ->expectsOutputToContain('1 compte(s) actif(s)')
            ->doesntExpectOutputToContain('mettez APP_ENV=production')
            ->doesntExpectOutputToContain('les erreurs exposeraient')
            ->doesntExpectOutputToContain('adresse publique en https:// attendue')
            ->doesntExpectOutputToContain('mot de passe public')
            ->doesntExpectOutputToContain('aucun e-mail ne part')
            ->doesntExpectOutputToContain('adresse réelle attendue');
    }
}
