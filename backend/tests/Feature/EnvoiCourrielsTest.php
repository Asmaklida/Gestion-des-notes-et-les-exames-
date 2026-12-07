<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\MotDePasseController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Envoi réel des e-mails : comportement quand le serveur SMTP fait défaut. */
class EnvoiCourrielsTest extends TestCase
{
    use RefreshDatabase;

    /** Serveur SMTP local sur un port fermé : la connexion est refusée immédiatement. */
    private function smtpInjoignable(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 2,
        ]);
    }

    public function test_un_serveur_smtp_en_panne_ne_casse_pas_la_demande_et_ne_revele_rien(): void
    {
        $this->seed();
        $this->smtpInjoignable();

        // Compte existant (envoi tenté, échoue) et adresse inconnue : même réponse.
        foreach (['etudiant@example.com', 'personne@example.com'] as $email) {
            $this->postJson('/api/mot-de-passe/oublie', ['email' => $email])
                ->assertOk()
                ->assertJsonPath('message', MotDePasseController::MESSAGE_ENVOI);
        }
    }

    public function test_la_commande_de_test_explique_un_serveur_injoignable(): void
    {
        $this->smtpInjoignable();

        $this->artisan('examnote:tester-courriel', ['destinataire' => 'test@example.com'])
            ->expectsOutputToContain('Serveur injoignable')
            ->assertFailed();
    }

    public function test_la_commande_de_test_signale_le_mode_journal(): void
    {
        config(['mail.default' => 'log']);

        $this->artisan('examnote:tester-courriel', ['destinataire' => 'test@example.com'])
            ->expectsOutputToContain('aucun e-mail ne part réellement')
            ->assertFailed();
    }

    public function test_la_commande_de_test_refuse_une_adresse_invalide(): void
    {
        $this->artisan('examnote:tester-courriel', ['destinataire' => 'pas-une-adresse'])
            ->assertExitCode(2);
    }
}
