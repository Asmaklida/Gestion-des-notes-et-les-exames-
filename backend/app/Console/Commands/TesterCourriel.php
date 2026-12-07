<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Envoie un e-mail de test avec la configuration actuelle (.env), pour vérifier
 * l'envoi réel avant que les utilisateurs ne demandent un nouveau mot de passe.
 */
class TesterCourriel extends Command
{
    protected $signature = 'examnote:tester-courriel {destinataire : Adresse qui doit recevoir le test}';

    protected $description = 'Envoie un e-mail de test et explique un éventuel échec';

    public function handle(): int
    {
        $destinataire = (string) $this->argument('destinataire');
        if (Validator::make(['email' => $destinataire], ['email' => 'email'])->fails()) {
            $this->error("« {$destinataire} » n'est pas une adresse e-mail valide.");

            return self::INVALID;
        }

        $mailer = (string) config('mail.default');
        $this->table(['Réglage', 'Valeur'], [
            ['MAIL_MAILER', $mailer],
            ['MAIL_HOST', (string) config("mail.mailers.smtp.host", '—')],
            ['MAIL_PORT', (string) config("mail.mailers.smtp.port", '—')],
            ['MAIL_USERNAME', (string) (config("mail.mailers.smtp.username") ?: '—')],
            ['MAIL_PASSWORD', config("mail.mailers.smtp.password") ? '(renseigné)' : '(vide)'],
            ['MAIL_FROM_ADDRESS', (string) config('mail.from.address')],
        ]);

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$mailer} : aucun e-mail ne part réellement (il est seulement consigné). Passez MAIL_MAILER=smtp dans .env, puis lancez php artisan config:clear.");

            return self::FAILURE;
        }

        try {
            Mail::raw(
                "Bonjour,\n\nCet e-mail de test confirme qu'ExamNote peut envoyer des messages, dont les liens de réinitialisation de mot de passe.\n\n— ExamNote, ".config('app.etablissement'),
                fn ($message) => $message->to($destinataire)->subject('ExamNote : e-mail de test')
            );
        } catch (TransportExceptionInterface $erreur) {
            $this->error('Échec de l\'envoi : '.$erreur->getMessage());
            $this->line($this->conseil($erreur->getMessage()));

            return self::FAILURE;
        }

        $this->info("E-mail de test envoyé à {$destinataire}. Vérifiez la boîte de réception (et les indésirables).");

        return self::SUCCESS;
    }

    private function conseil(string $message): string
    {
        if (preg_match('/\b(535|534|530)\b|Username and Password not accepted|authenticat/i', $message)) {
            return 'Identifiants refusés. Avec Gmail, MAIL_PASSWORD doit être un « mot de passe d\'application » de 16 caractères (compte Google → Sécurité → Validation en deux étapes → Mots de passe des applications), pas le mot de passe habituel du compte.';
        }
        if (preg_match('/Connection could not be established|timed out|refused|getaddrinfo|unable to connect/i', $message)) {
            return 'Serveur injoignable. Vérifiez MAIL_HOST et MAIL_PORT (Gmail : smtp.gmail.com, port 587) et qu\'un pare-feu ou antivirus ne bloque pas la connexion sortante.';
        }

        return 'Vérifiez les réglages MAIL_* de .env, puis lancez php artisan config:clear.';
    }
}
