<?php

namespace Tests\Feature;

use App\Models\SessionDeliberation;
use App\Models\User;
use App\Notifications\ResultatsPubliesEmail;
use App\Providers\AppServiceProvider;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** E-mail « Résultats publiés » et redirection des e-mails de démonstration. */
class ResultatsEmailTest extends TestCase
{
    use RefreshDatabase;

    protected SessionDeliberation $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // Les seeders coupent l'e-mail le temps du remplissage : on le rétablit.
        config(['academique.notifications.email_resultats' => true]);
        $this->session = SessionDeliberation::whereNotNull('published_at')->firstOrFail();
    }

    public function test_chaque_etudiant_de_la_session_recoit_un_email_en_file_d_attente(): void
    {
        Notification::fake();

        app(NotificationService::class)->resultatsPublies($this->session);

        $etudiants = User::whereHas('etudiant.deliberations', fn ($q) => $q->where('session_deliberation_id', $this->session->id))->get();
        $this->assertNotEmpty($etudiants);
        Notification::assertSentTo($etudiants, ResultatsPubliesEmail::class);
        Notification::assertNotSentTo(User::where('email', 'etudiant37@example.com')->first(), ResultatsPubliesEmail::class);
        $this->assertInstanceOf(ShouldQueue::class, new ResultatsPubliesEmail($this->session));
    }

    public function test_l_email_annonce_la_session_sans_donner_de_note(): void
    {
        $etudiant = User::where('email', 'etudiant@example.com')->firstOrFail();
        $mail = (new ResultatsPubliesEmail($this->session))->toMail($etudiant);
        $texte = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        $this->assertSame('Vos résultats sont publiés : Développement Digital · Semestre 1', $mail->subject);
        $this->assertSame('Bonjour Ayoub,', $mail->greeting);
        $this->assertStringEndsWith('/etudiant/resultats', $mail->actionUrl);
        $this->assertDoesNotMatchRegularExpression('/\d+,\d{2}|\d+\.\d{2}/', $texte, 'Aucune moyenne dans l’e-mail.');
    }

    public function test_l_email_peut_etre_desactive(): void
    {
        Notification::fake();
        config(['academique.notifications.email_resultats' => false]);

        app(NotificationService::class)->resultatsPublies($this->session);

        Notification::assertNotSentTo(User::where('email', 'etudiant@example.com')->first(), ResultatsPubliesEmail::class);
    }

    public function test_la_redirection_de_demonstration_envoie_tout_a_une_adresse(): void
    {
        config(['mail.redirection' => 'demo@exemple.test', 'mail.default' => 'array']);
        (new AppServiceProvider($this->app))->boot();

        User::where('email', 'etudiant@example.com')->firstOrFail()->notifyNow(new ResultatsPubliesEmail($this->session));

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        // Les seeders n'envoient aucun e-mail : seul celui-ci est parti.
        $this->assertCount(1, $messages);
        $this->assertSame(['demo@exemple.test'], array_map(fn ($a) => $a->getAddress(), $messages[0]->getOriginalMessage()->getTo()));
    }

    public function test_pas_de_redirection_en_production(): void
    {
        config(['mail.redirection' => 'demo@exemple.test', 'mail.default' => 'array']);
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();
        $this->app['env'] = 'testing';

        User::where('email', 'etudiant@example.com')->firstOrFail()->notifyNow(new ResultatsPubliesEmail($this->session));

        $message = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()[0];
        $this->assertSame(['etudiant@example.com'], array_map(fn ($a) => $a->getAddress(), $message->getOriginalMessage()->getTo()));
    }
}
