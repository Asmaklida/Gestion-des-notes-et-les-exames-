<?php

namespace Tests\Feature;

use App\Models\Deliberation;
use App\Models\JournalActivite;
use App\Models\Note;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrections réservées à l'administration : une note validée (verrouillée pour
 * l'enseignant) et une décision validée, toujours avant publication.
 */
class CorrectionsAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function connexion(string $email): string
    {
        $jeton = $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
        $this->app['auth']->forgetGuards();

        return $jeton;
    }

    /** Note validée d'une filière dont les résultats ne sont pas publiés (ou le sont). */
    private function noteValidee(string $filiere): Note
    {
        return Note::where('statut', 'valide')->whereNotNull('valeur')
            ->whereHas('examen.affectation.module.filiere', fn ($q) => $q->where('code', $filiere))
            ->whereHas('examen.affectation.module.semestre', fn ($q) => $q->where('numero', 1))
            ->firstOrFail();
    }

    public function test_l_administrateur_corrige_une_note_validee_avec_un_motif_trace(): void
    {
        $note = $this->noteValidee('ID');
        $nouvelle = (float) $note->valeur === 13.0 ? 12 : 13;
        $jeton = $this->connexion('admin@example.com');

        $this->withToken($jeton)->getJson('/api/examens/'.$note->examen_id.'/etudiants')
            ->assertOk()->assertJsonPath('data.resultats_publies', false);

        $this->withToken($jeton)->putJson('/api/notes/'.$note->id, ['valeur' => $nouvelle])
            ->assertStatus(422)->assertJsonValidationErrors('motif');

        $this->withToken($jeton)->putJson('/api/notes/'.$note->id, ['valeur' => $nouvelle, 'motif' => 'Erreur de report de la copie'])
            ->assertOk();

        $this->assertEquals($nouvelle, (float) $note->refresh()->valeur);
        $this->assertSame('valide', $note->statut);
        $entree = JournalActivite::where('action', 'note.modifiee')->latest('id')->firstOrFail();
        $this->assertSame('Erreur de report de la copie', $entree->details['motif']);
    }

    public function test_une_note_d_un_semestre_publie_ne_change_que_par_reclamation(): void
    {
        $note = $this->noteValidee('DD');
        $jeton = $this->connexion('admin@example.com');

        $this->withToken($jeton)->getJson('/api/examens/'.$note->examen_id.'/etudiants')
            ->assertOk()->assertJsonPath('data.resultats_publies', true);

        $this->withToken($jeton)->putJson('/api/notes/'.$note->id, ['valeur' => 19, 'motif' => 'Tentative après publication'])
            ->assertStatus(422)->assertJsonValidationErrors('note');
        $this->assertNotEquals(19, (float) $note->refresh()->valeur);
    }

    public function test_l_enseignant_ne_peut_pas_corriger_une_note_validee(): void
    {
        $note = $this->noteValidee('ID');

        $this->withToken($this->connexion('enseignant@example.com'))
            ->putJson('/api/notes/'.$note->id, ['valeur' => 13, 'motif' => 'Je me suis trompé'])
            ->assertForbidden();
    }

    public function test_l_administrateur_rouvre_une_decision_validee_et_la_session_repasse_en_cours(): void
    {
        $deliberation = Deliberation::whereNotNull('validated_at')
            ->whereHas('session', fn ($q) => $q->whereNull('published_at'))->firstOrFail();
        $deliberation->session->update(['statut' => 'valide']);

        $this->withToken($this->connexion('jury@example.com'))
            ->postJson('/api/deliberations/'.$deliberation->id.'/rouvrir')->assertForbidden();

        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/deliberations/'.$deliberation->id.'/rouvrir')->assertOk();

        $this->assertNull($deliberation->refresh()->validated_at);
        $this->assertSame('en_cours', $deliberation->session->refresh()->statut);
        $this->assertTrue(JournalActivite::where('action', 'decision.rouverte')->exists());
    }
}
