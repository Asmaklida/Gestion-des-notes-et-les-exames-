<?php

namespace App\Providers;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Démonstration : les comptes fictifs (@example.com) ne peuvent rien
        // recevoir ; MAIL_REDIRECTION envoie tous les e-mails à une seule
        // adresse. Jamais en production, où chaque destinataire reçoit le sien.
        $redirection = config('mail.redirection');
        if ($redirection && ! $this->app->isProduction()) {
            Mail::alwaysTo($redirection);
        }
    }
}
