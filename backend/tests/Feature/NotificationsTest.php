<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Examen;
use App\Models\Module;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function jeton(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }

    private function types(string $email): array
    {
        return array_column(User::where('email', $email)->firstOrFail()->notifications->pluck('data')->all(), 'type');
    }

    public function test_la_publication_previent_les_etudiants_de_la_session(): void
    {
        // La session DD est publiée par les données de démonstration.
        $reponse = $this->withToken($this->jeton('etudiant@example.com'))->getJson('/api/notifications')->assertOk();
        $this->assertGreaterThanOrEqual(1, $reponse->json('data.non_lues'));
        $this->assertSame('Résultats publiés', $reponse->json('data.notifications.0.titre'));
        $this->assertStringContainsString('Développement Digital', $reponse->json('data.notifications.0.message'));
        $this->assertSame('/etudiant/resultats', $reponse->json('data.notifications.0.lien'));

        // Un étudiant d'une autre filière n'est pas concerné.
        $this->assertNotContains('resultats_publies', $this->types('etudiant15@example.com'));
    }

    public function test_un_nouvel_examen_previent_les_etudiants_inscrits_seulement(): void
    {
        $module = Module::where('code', 'M101')->firstOrFail();
        $affectation = Affectation::where('module_id', $module->id)->firstOrFail();

        $this->withToken($this->jeton('admin@example.com'))->postJson('/api/examens', [
            'affectation_id' => $affectation->id, 'date_examen' => '2027-03-02', 'heure_debut' => '08:30',
            'salle' => 'B12', 'type' => 'devoir', 'session' => 'normale', 'coefficient' => 1, 'statut' => 'programme',
        ])->assertCreated();

        $notification = User::where('email', 'etudiant@example.com')->firstOrFail()
            ->notifications->firstWhere('data.type', 'examen_programme');
        $this->assertNotNull($notification);
        $this->assertSame('Programmation Web : devoir du 02/03/2027, à 08:30, salle B12.', $notification->data['message']);
        $this->assertNotContains('examen_programme', $this->types('etudiant29@example.com')); // filière GE
    }

    public function test_des_notes_validees_previennent_le_jury_de_la_session_non_publiee(): void
    {
        // R102 (Infrastructure Digitale, semestre 1) : session ID en cours, jurys 1 et 2.
        $examen = Examen::whereHas('affectation.module', fn ($q) => $q->where('code', 'R102'))->firstOrFail();
        $auteur = User::where('email', 'enseignant@example.com')->firstOrFail();

        app(NotificationService::class)->notesValidees($examen, $auteur);

        $this->assertContains('notes_validees', $this->types('jury@example.com'));
        $this->assertContains('notes_validees', $this->types('jury2@example.com'));
        $this->assertNotContains('notes_validees', $this->types('jury3@example.com'));
        $this->assertNotContains('notes_validees', $this->types('admin@example.com'));
    }

    public function test_marquer_comme_lu_et_proprietaire_uniquement(): void
    {
        $jeton = $this->jeton('etudiant@example.com');
        $id = $this->withToken($jeton)->getJson('/api/notifications')->json('data.notifications.0.id');

        // Un autre utilisateur ne peut ni voir ni marquer cette notification.
        // Les tests gardent l'utilisateur authentifié entre deux requêtes : on
        // l'oublie juste avant d'utiliser le jeton de l'autre compte.
        $autre = $this->jeton('etudiant2@example.com');
        $this->app['auth']->forgetGuards();
        $this->withToken($autre)->postJson("/api/notifications/{$id}/lue")->assertNotFound();
        $this->assertNotContains($id, array_column($this->withToken($autre)->getJson('/api/notifications')->json('data.notifications'), 'id'));

        $this->app['auth']->forgetGuards();
        $this->withToken($jeton)->postJson("/api/notifications/{$id}/lue")->assertOk()->assertJsonPath('data.lue', true);
        $this->withToken($jeton)->postJson('/api/notifications/tout-lu')->assertOk();
        $this->withToken($jeton)->getJson('/api/notifications')->assertJsonPath('data.non_lues', 0);
    }

    public function test_sans_connexion_les_notifications_sont_inaccessibles(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
    }
}
