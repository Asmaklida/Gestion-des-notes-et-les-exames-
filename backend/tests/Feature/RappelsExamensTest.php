<?php

namespace Tests\Feature;

use App\Models\Examen;
use App\Models\User;
use App\Notifications\NotificationApplication;
use App\Notifications\RappelExamenEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RappelsExamensTest extends TestCase
{
    use RefreshDatabase;

    private User $etudiant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Notification::fake();
        $this->etudiant = User::where('email', 'etudiant@example.com')->firstOrFail(); // DD, semestre 1
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function connexion(string $email): string
    {
        $jeton = $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
        $this->app['auth']->forgetGuards();

        return $jeton;
    }

    private function examenDuDix8(string $codeModule): Examen
    {
        return Examen::whereDate('date_examen', '2027-01-18')
            ->whereHas('affectation.module', fn ($q) => $q->where('code', $codeModule))->firstOrFail();
    }

    public function test_la_veille_chaque_etudiant_recoit_un_seul_rappel_pour_ses_examens_du_lendemain(): void
    {
        Carbon::setTestNow('2027-01-17 18:00:00');

        $this->artisan('examens:rappels')
            ->expectsOutputToContain('6 examen(s)')
            ->assertSuccessful();

        // Ses deux examens (M101 le matin, M102 l'après-midi) dans une seule notification.
        Notification::assertSentToTimes($this->etudiant, NotificationApplication::class, 1);
        Notification::assertSentTo($this->etudiant, NotificationApplication::class, function ($n) {
            return $n->type === 'rappel_examen'
                && $n->titre === 'Rappel : 2 examens'
                && str_starts_with($n->message, 'Demain, lundi 18 janvier 2027 — Programmation Web (examen), 08:30 – 11:30, salle A101 ; Bases de données')
                && $n->lien === '/etudiant/agenda?mois=2027-01';
        });
        Notification::assertSentToTimes($this->etudiant, RappelExamenEmail::class, 1);
        Notification::assertSentTo($this->etudiant, RappelExamenEmail::class, fn ($mail) => count($mail->examens) === 2);

        // Un étudiant d'une autre filière ne reçoit que ses propres examens.
        $autre = User::whereHas('etudiant.inscriptions.filiere', fn ($q) => $q->where('code', 'ID'))->where('is_active', true)->firstOrFail();
        Notification::assertSentTo($autre, NotificationApplication::class, fn ($n) => str_contains($n->message, 'Réseaux') && ! str_contains($n->message, 'Programmation'));

        $this->assertSame(0, Examen::whereDate('date_examen', '2027-01-18')->whereNull('rappel_envoye_at')->count());

        // Pas de second rappel le même soir, sauf à le forcer.
        $this->artisan('examens:rappels')->expectsOutputToContain('0 examen(s), 0 étudiant(s)')->assertSuccessful();
        $this->artisan('examens:rappels --date=2027-01-18 --force')->expectsOutputToContain('6 examen(s)')->assertSuccessful();
        Notification::assertSentToTimes($this->etudiant, NotificationApplication::class, 2);
    }

    public function test_sans_email_la_cloche_suffit_et_un_compte_inactif_n_est_pas_prevenu(): void
    {
        config(['academique.rappels.email' => false]);
        $this->etudiant->update(['is_active' => false]);
        $actif = User::whereHas('etudiant.inscriptions.filiere', fn ($q) => $q->where('code', 'DD'))
            ->where('is_active', true)->firstOrFail();

        $this->artisan('examens:rappels --date=2027-01-18')->assertSuccessful();

        Notification::assertNotSentTo($this->etudiant, NotificationApplication::class);
        Notification::assertSentTo($actif, NotificationApplication::class);
        Notification::assertNotSentTo($actif, RappelExamenEmail::class);
    }

    public function test_l_administrateur_envoie_un_rappel_depuis_l_agenda(): void
    {
        $examen = $this->examenDuDix8('M101');
        $jeton = $this->connexion('admin@example.com');

        $reponse = $this->withToken($jeton)->postJson("/api/examens/{$examen->id}/rappel")->assertOk();
        $this->assertMatchesRegularExpression('/^Rappel envoyé à \d+ étudiant\(s\) : cloche et e-mail\.$/', $reponse->json('message'));
        $this->assertNotNull($reponse->json('data.rappel_envoye_at'));
        Notification::assertSentTo($this->etudiant, NotificationApplication::class,
            fn ($n) => $n->titre === 'Rappel d’examen' && str_starts_with($n->message, 'Lundi 18 janvier 2027 — Programmation Web'));

        // Un examen passé ou terminé ne se rappelle pas.
        $passe = Examen::whereDate('date_examen', '2026-11-20')->firstOrFail();
        $this->withToken($jeton)->postJson("/api/examens/{$passe->id}/rappel")->assertStatus(422);

        // Réservé à l'administration.
        $this->withToken($this->connexion('enseignant@example.com'))->postJson("/api/examens/{$examen->id}/rappel")->assertForbidden();
    }

    public function test_deplacer_un_examen_rearme_son_rappel(): void
    {
        $examen = $this->examenDuDix8('M101');
        $examen->update(['rappel_envoye_at' => now()]);
        $jeton = $this->connexion('admin@example.com');
        $donnees = fn (array $changements) => [...$examen->only(['affectation_id', 'duree', 'salle', 'type', 'session', 'coefficient', 'statut']),
            'date_examen' => '2027-01-18', 'heure_debut' => '08:30', ...$changements];

        $this->withToken($jeton)->putJson("/api/examens/{$examen->id}", $donnees(['salle' => 'A101']))->assertOk();
        $this->assertNotNull($examen->refresh()->rappel_envoye_at); // simple changement sans effet sur le créneau

        $this->withToken($jeton)->putJson("/api/examens/{$examen->id}", $donnees(['date_examen' => '2027-01-19']))->assertOk();
        $this->assertNull($examen->refresh()->rappel_envoye_at);
    }

    public function test_le_contenu_de_l_email(): void
    {
        $mail = (new RappelExamenEmail('demain, lundi 18 janvier 2027', ['Programmation Web (examen), 08:30 – 11:30, salle A101'], '/etudiant/agenda?mois=2027-01'))
            ->toMail($this->etudiant);

        $this->assertSame('Rappel : votre examen demain, lundi 18 janvier 2027', $mail->subject);
        $this->assertContains('• Programmation Web (examen), 08:30 – 11:30, salle A101', $mail->introLines);
        $this->assertStringEndsWith('/etudiant/agenda?mois=2027-01', $mail->actionUrl);
    }

    public function test_la_tache_est_planifiee_chaque_soir(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('examens:rappels')->assertSuccessful();
    }
}
