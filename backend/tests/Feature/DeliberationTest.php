<?php

namespace Tests\Feature;

use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliberationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_les_resultats_ne_sont_pas_visibles_par_le_etudiant_avant_publication(): void
    {
        $jeton = $this->connexion('etudiant@example.com');

        $this->withToken($jeton)->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->assertJsonPath('data.disponible', true); // la session DD de démonstration est publiée

        $session = SessionDeliberation::where('statut', 'en_cours')->firstOrFail();
        $deliberation = $session->deliberations()->firstOrFail();

        $this->withToken($jeton)->getJson('/api/deliberations/'.$deliberation->id)->assertForbidden();
    }

    public function test_un_resultat_incomplet_ne_peut_pas_etre_valide(): void
    {
        $etudiant = Etudiant::where('matricule', 'ENF-2026-021')->firstOrFail();
        $deliberation = Deliberation::where('etudiant_id', $etudiant->id)
            ->whereHas('session', fn ($q) => $q->whereNull('published_at'))
            ->first();

        if (! $deliberation) {
            $session = SessionDeliberation::where('statut', 'en_cours')->firstOrFail();
            app(\App\Services\DeliberationService::class)->preparerSession($session);
            $deliberation = Deliberation::where('etudiant_id', $etudiant->id)->firstOrFail();
        }

        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/deliberations/'.$deliberation->id.'/valider')
            ->assertUnprocessable();
    }

    public function test_modifier_une_decision_sans_justification_est_refuse(): void
    {
        $deliberation = Deliberation::whereHas('session', fn ($q) => $q->where('statut', 'en_cours'))
            ->whereNotNull('decision_proposee')
            ->where('decision_proposee', '!=', 'incomplet')
            ->firstOrFail();
        $autre = $deliberation->decision_proposee === 'admis' ? 'ajourne' : 'admis';

        $this->withToken($this->connexion('jury@example.com'))
            ->putJson('/api/deliberations/'.$deliberation->id, ['decision_finale' => $autre])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('justification')
            // Le message principal dit pourquoi, au lieu d'un « données invalides » générique.
            ->assertJsonPath('message', 'Une justification est obligatoire pour modifier la décision proposée.');
    }

    public function test_la_decision_modifiee_est_renvoyee_avec_son_etudiant(): void
    {
        $deliberation = Deliberation::with('etudiant')
            ->whereHas('session', fn ($q) => $q->where('statut', 'en_cours'))
            ->whereNull('validated_at')
            ->whereNotNull('decision_proposee')
            ->where('decision_proposee', '!=', 'incomplet')
            ->firstOrFail();
        $autre = $deliberation->decision_proposee === 'admis' ? 'ajourne' : 'admis';

        // L'écran remplace la ligne par la réponse : matricule et nom doivent y être.
        $this->withToken($this->connexion('jury@example.com'))
            ->putJson('/api/deliberations/'.$deliberation->id, [
                'decision_finale' => $autre,
                'justification' => 'Décision revue en séance.',
            ])
            ->assertOk()
            ->assertJsonPath('data.matricule', $deliberation->etudiant->matricule)
            ->assertJsonPath('data.nom_complet', $deliberation->etudiant->nom_complet);
    }

    public function test_une_session_publiee_est_figee(): void
    {
        $session = SessionDeliberation::where('statut', 'publie')->firstOrFail();

        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/sessions-deliberation/'.$session->id.'/preparer')
            ->assertUnprocessable();

        $this->withToken($this->connexion('jury@example.com'))
            ->putJson('/api/sessions-deliberation/'.$session->id, ['date_deliberation' => now()->toDateString()])
            ->assertUnprocessable();
    }

    public function test_un_enseignant_ne_peut_pas_publier_les_resultats(): void
    {
        $session = SessionDeliberation::where('statut', 'en_cours')->firstOrFail();

        $this->withToken($this->connexion('enseignant@example.com'))
            ->postJson('/api/sessions-deliberation/'.$session->id.'/publier')
            ->assertForbidden();
    }

    public function test_les_exports_pdf_et_excel_sont_generes(): void
    {
        $admin = $this->connexion('admin@example.com');
        $etudiant = Etudiant::where('matricule', 'ENF-2026-001')->firstOrFail();
        $session = SessionDeliberation::where('statut', 'publie')->firstOrFail();

        $pdf = $this->withToken($admin)->get('/api/exports/releve/'.$etudiant->id.'?format=pdf');
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $xlsx = $this->withToken($admin)->get('/api/exports/proces-verbal/'.$session->id.'?format=xlsx');
        $xlsx->assertOk();
    }

    private function connexion(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }
}
