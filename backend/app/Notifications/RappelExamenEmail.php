<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail de rappel d'examen, en plus de la cloche. Mis en file d'attente
 * (`php artisan queue:work`), comme l'e-mail « Résultats publiés ».
 *
 * @param  list<string>  $examens  « Programmation Web (examen), 08:30 – 11:30, salle A101 »
 */
class RappelExamenEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $jour,
        public array $examens,
        public string $lien,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plusieurs = count($this->examens) > 1;
        $message = (new MailMessage)
            ->subject(($plusieurs ? 'Rappel : vos examens ' : 'Rappel : votre examen ').$this->jour)
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line(($plusieurs ? 'Vous avez '.count($this->examens).' examens ' : 'Vous avez un examen ').$this->jour.' :');

        foreach ($this->examens as $examen) {
            $message->line('• '.$examen);
        }

        return $message
            ->line('Pensez à vous présenter un quart d’heure avant le début, avec votre carte d’étudiant.')
            ->action('Voir mon agenda', rtrim(config('app.frontend_url'), '/').$this->lien)
            ->salutation('L’équipe ExamNote — '.config('app.etablissement'));
    }
}
