<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail « mot de passe oublié » : lien vers la page de réinitialisation du frontend. */
class ReinitialisationMotDePasse extends Notification
{
    public function __construct(public readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function lien(object $notifiable): string
    {
        return rtrim(config('app.frontend_url'), '/').'/reinitialiser-mot-de-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe ExamNote')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Vous recevez cet e-mail car une réinitialisation du mot de passe de votre compte ExamNote a été demandée.')
            ->action('Choisir un nouveau mot de passe', $this->lien($notifiable))
            ->line("Ce lien est valable {$minutes} minutes et ne peut servir qu'une fois.")
            ->line('Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : votre mot de passe actuel reste valable.')
            ->salutation('L’équipe ExamNote — '.config('app.etablissement'));
    }
}
