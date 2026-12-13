<?php

namespace App\Notifications;

use App\Models\SessionDeliberation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail « Résultats publiés », en plus de la cloche.
 *
 * Mis en file d'attente : la publication répond tout de suite, l'envoi se fait
 * en arrière-plan (`php artisan queue:work`). Aucune note dans l'e-mail :
 * l'étudiant les consulte une fois connecté.
 */
class ResultatsPubliesEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SessionDeliberation $session) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->session->loadMissing('filiere', 'semestre', 'anneeUniversitaire');
        $libelle = "{$this->session->filiere?->nom} · {$this->session->semestre?->nom}";

        return (new MailMessage)
            ->subject("Vos résultats sont publiés : {$libelle}")
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line("Le jury a publié les résultats de {$libelle} ({$this->session->anneeUniversitaire?->libelle}).")
            ->line('Votre moyenne, votre mention et la décision du jury sont disponibles dans votre espace étudiant, ainsi que votre relevé de notes en PDF.')
            ->action('Consulter mes résultats', rtrim(config('app.frontend_url'), '/').'/etudiant/resultats')
            ->line('Pour des raisons de confidentialité, aucune note ne figure dans cet e-mail.')
            ->salutation('L’équipe ExamNote — '.config('app.etablissement'));
    }
}
