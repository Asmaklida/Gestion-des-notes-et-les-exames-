<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification affichée dans la cloche de l'application (table notifications).
 * Pas d'e-mail : seulement l'historique consultable depuis l'interface.
 */
class NotificationApplication extends Notification
{
    use Queueable;

    public function __construct(
        public string $type,
        public string $titre,
        public string $message,
        public ?string $lien = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'titre' => $this->titre,
            'message' => $this->message,
            'lien' => $this->lien,
        ];
    }
}
